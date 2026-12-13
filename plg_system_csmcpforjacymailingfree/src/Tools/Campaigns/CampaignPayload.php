<?php
/**
 * @package     MCP for AcyMailing
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacymailingfree\Tools\Campaigns;

\defined('_JEXEC') or die;

/**
 * Shared schema + validation for create_acym_campaign / update_acym_campaign.
 * Mirrors the mail columns the vendor's Campaigns\Edition::saveEditEmail()
 * writes.
 */
final class CampaignPayload
{
	/**
	 * Mail columns this add-on writes. `headers` (raw HTML for the <head> of
	 * every email and archive page) is deliberately not one of them: edit it in
	 * AcyMailing's editor.
	 */
	public const MAIL_TEXT_FIELDS = ['name', 'subject', 'preheader', 'from_name', 'from_email', 'reply_to_name', 'reply_to_email', 'bcc', 'bounce_email', 'stylesheet'];

	public static function schema(): array
	{
		return [
			'name'           => ['type' => 'string', 'description' => 'Internal campaign name. Defaults to the subject.'],
			'subject'        => ['type' => 'string'],
			'preheader'      => ['type' => 'string', 'description' => 'Inbox preview text.'],
			'body_html'      => ['type' => 'string', 'description' => 'Full HTML body. Refused if it could run script in a browser: script/iframe/object/embed/form/base/svg/math elements, event-handler attributes (onclick=, onerror=...), javascript:/vbscript: links and data: URLs other than images. No mail client runs these.'],
			'stylesheet'     => ['type' => 'string', 'description' => 'Extra CSS inlined at send time.'],
			'from_name'      => ['type' => 'string', 'description' => 'Empty = configuration default.'],
			'from_email'     => ['type' => 'string'],
			'reply_to_name'  => ['type' => 'string'],
			'reply_to_email' => ['type' => 'string'],
			'bcc'            => ['type' => 'string', 'description' => 'Gets a copy of every personalised email (each with that person\'s unsubscribe and profile links). Sending a mail with a BCC needs allow_bcc: true.'],
			'bounce_email'   => ['type' => 'string', 'description' => 'Return-path for bounces. Empty = configuration default.'],
			'tracking'       => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Open/click tracking for this mail.'],
			'list_ids'       => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Target lists (replaces the current set on update).'],
			'template_id'    => ['type' => 'integer', 'description' => 'Copy body, stylesheet and editor settings from a template (list_acym_templates). body_html, if given, wins.'],
		];
	}

	/** @return array<string,mixed>|string mail columns, or an error */
	public static function mailFields(array $a): array|string
	{
		$out = [];
		foreach (self::MAIL_TEXT_FIELDS as $k) {
			if (array_key_exists($k, $a)) {
				$out[$k] = (string) $a[$k];
			}
		}
		foreach (['from_email', 'reply_to_email', 'bounce_email'] as $k) {
			if (!empty($out[$k]) && !filter_var($out[$k], FILTER_VALIDATE_EMAIL)) {
				return $k . ' is not a valid email address.';
			}
		}
		foreach (array_map('trim', explode(',', $out['bcc'] ?? '')) as $addr) {
			if ($addr !== '' && !filter_var($addr, FILTER_VALIDATE_EMAIL)) {
				return 'bcc must be email addresses separated by commas.';
			}
		}
		if (array_key_exists('body_html', $a)) {
			$out['body'] = (string) $a['body_html'];
		}
		// AcyMailing strips only <script>...</script>, in one non-recursive pass.
		// Script in an email does nothing in a mail client, but the same HTML is
		// shown in AcyMailing's admin preview and the online archive, so anything
		// that could run is refused. The body is parsed as HTML (a regex can't
		// see past quoting, "/" separators or entity-encoded schemes).
		if (isset($out['body']) && ($why = self::unsafeHtml($out['body'])) !== null) {
			return 'body_html was not accepted: ' . $why . ' Email clients ignore these, and AcyMailing\'s preview and online archive would run them. Remove it and try again.';
		}
		if (isset($out['stylesheet']) && ($why = self::unsafeCss($out['stylesheet'])) !== null) {
			return 'stylesheet was not accepted: ' . $why;
		}
		if (array_key_exists('tracking', $a)) {
			$out['tracking'] = (int) $a['tracking'] ? 1 : 0;
		}

		return $out;
	}

	/** Elements nothing in an email needs and that can run code or load pages. */
	private const UNSAFE_ELEMENTS = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'base',
		'svg', 'math', 'animate', 'set', 'animatemotion', 'animatetransform', 'portal', 'template', 'noscript', 'xml'];

	/** Attributes whose value is fetched or followed as a URL. */
	private const URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'xlink:href', 'values', 'to', 'from', 'srcdoc',
		'data', 'background', 'poster', 'lowsrc', 'dynsrc', 'longdesc', 'cite', 'srcset', 'ping'];

	/** Why this HTML could run code in a browser, or null when it can't. */
	public static function unsafeHtml(string $html): ?string
	{
		// Belt and braces for what a parser might not see as an element.
		if (preg_match('/<\s*\/?\s*(script|svg|math)\b/i', $html) === 1) {
			return 'it contains a script, svg or math element.';
		}
		// Browsers accept "/" or a closing quote right before an attribute name;
		// libxml's parser doesn't always, so look at the raw tags as well.
		if (preg_match('/<[a-z][^>]*?[\s\/"\']on[a-z]+\s*=/i', $html) === 1) {
			return 'it contains an event-handler attribute (on...=).';
		}

		if (!class_exists(\DOMDocument::class)) {
			return preg_match('/[\s\/"\']on[a-z]+\s*=|javascript\s*:|vbscript\s*:|&#/i', $html) === 1
				? 'it contains an event-handler attribute or a script link.' : null;
		}

		$doc  = new \DOMDocument();
		$prev = libxml_use_internal_errors(true);
		$doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);

		foreach ($doc->getElementsByTagName('*') as $el) {
			$tag = strtolower($el->nodeName);
			if (\in_array($tag, self::UNSAFE_ELEMENTS, true)) {
				return 'it contains a <' . $tag . '> element.';
			}
			if ($tag === 'link' && strtolower((string) $el->getAttribute('rel')) !== 'stylesheet') {
				return 'it contains a <link> element that is not a stylesheet.';
			}
			if ($tag === 'meta' && $el->hasAttribute('http-equiv')) {
				return 'it contains a <meta http-equiv> element (it can redirect the page).';
			}
			foreach ($el->attributes ?? [] as $attr) {
				$name = strtolower($attr->nodeName);
				if (str_starts_with($name, 'on')) {
					return 'it contains an event-handler attribute (' . $name . ').';
				}
				$value = (string) $attr->nodeValue;
				if ($name === 'style' && self::unsafeCss($value) !== null) {
					return 'a style attribute contains a script expression or script URL.';
				}
				if (\in_array($name, self::URL_ATTRIBUTES, true) || str_ends_with($name, ':href')) {
					foreach (preg_split('/[\s,]+/', $value) ?: [] as $part) {
						if (self::unsafeUrl($part)) {
							return 'the ' . $name . ' attribute holds a javascript:, vbscript: or data: URL.';
						}
					}
					if (self::unsafeUrl($value)) {
						return 'the ' . $name . ' attribute holds a javascript:, vbscript: or data: URL.';
					}
				}
			}
		}

		return null;
	}

	/** Why this CSS could run code, or null. */
	public static function unsafeCss(string $css): ?string
	{
		$flat = strtolower((string) preg_replace('/[[:cntrl:]\s\\\\]+|\/\*.*?\*\//s', '', html_entity_decode($css, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

		if (str_contains($flat, '</style') || str_contains($flat, '<script')) {
			return 'it closes the style block or opens a script.';
		}
		if (preg_match('/expression\(|javascript:|vbscript:|behavior:|-moz-binding/', $flat) === 1) {
			return 'it contains a CSS expression, behavior, binding or script URL.';
		}

		return null;
	}

	/** A URL that would run script (or inline HTML) when followed. Images as data: URLs are fine. */
	private static function unsafeUrl(string $url): bool
	{
		$u = strtolower((string) preg_replace('/[[:cntrl:]\s]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

		if (str_starts_with($u, 'javascript:') || str_starts_with($u, 'vbscript:') || str_starts_with($u, 'livescript:')) {
			return true;
		}

		return str_starts_with($u, 'data:') && preg_match('#^data:image/(png|jpe?g|gif|webp);#', $u) !== 1;
	}
}
