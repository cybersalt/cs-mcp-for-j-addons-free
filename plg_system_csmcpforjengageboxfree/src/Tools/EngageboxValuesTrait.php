<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;

/**
 * Checking arguments. A wrong value always stops the whole call: nothing is
 * changed to something close, and nothing is written.
 */
trait EngageboxValuesTrait
{
	protected function ebNothing(): string
	{
		return $this->getRequiredPermission() === 'write' ? 'Nothing was saved. ' : '';
	}

	protected function ebBad(string $message): never
	{
		throw new McpException(-32602, $this->ebNothing() . $message);
	}

	/** Unknown names, and null, which could mean "leave it" or "empty it". */
	protected function ebCheckArguments(array $arguments): void
	{
		$known   = array_keys((array) ($this->getInputSchema()['properties'] ?? []));
		$unknown = array_diff(array_map('strval', array_keys($arguments)), $known);
		if ($unknown !== []) {
			$this->ebBad($this->getName() . ' has no argument named ' . $this->ebShow(implode(', ', $unknown)) . '. Arguments: ' . ($known ? implode(', ', $known) : '(none)') . '.');
		}
		foreach ($arguments as $name => $value) {
			if ($value === null) {
				$this->ebBad("$name is null. Leave it out to keep what is stored, or send the value it should have.");
			}
		}
		foreach ((array) ($this->getInputSchema()['required'] ?? []) as $name) {
			if (!array_key_exists($name, $arguments)) {
				$this->ebBad("$name is required.");
			}
		}
	}

	/** A value in a message: as JSON, so typed text cannot pass for the message itself. */
	protected function ebShow(mixed $v): string
	{
		$s = (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return mb_strlen($s) > 160 ? mb_substr($s, 0, 157) . '…' . (is_string($v) ? '"' : '') : $s;
	}

	protected function ebInt(mixed $v, string $label, int $min = 0, int $max = PHP_INT_MAX): int
	{
		if ((!is_int($v) && !(is_string($v) && preg_match('/^-?\d{1,18}$/', $v))) || (int) $v < $min || (int) $v > $max) {
			$this->ebBad("$label must be a whole number" . ($max === PHP_INT_MAX ? " of $min or more" : " from $min to $max") . '; got ' . $this->ebShow($v) . '.');
		}

		return (int) $v;
	}

	protected function ebBool(mixed $v, string $label): bool
	{
		if (!is_bool($v)) {
			$this->ebBad("$label must be true or false; got " . $this->ebShow($v) . '.');
		}

		return $v;
	}

	/** @param string[] $allowed */
	protected function ebEnum(mixed $v, string $label, array $allowed, string $hint = ''): string
	{
		$v = is_int($v) ? (string) $v : $v;
		if (!is_string($v) || !in_array($v, array_map('strval', $allowed), true)) {
			$this->ebBad("$label must be one of " . implode(', ', $allowed) . '; got ' . $this->ebShow($v) . '.' . ($hint !== '' ? ' ' . $hint : ''));
		}

		return $v;
	}

	/** Any text: valid UTF-8, no control characters except line breaks and tabs. */
	protected function ebString(mixed $v, string $label, int $max = 60000): string
	{
		if (!is_string($v)) {
			$this->ebBad("$label must be text; got " . $this->ebShow($v) . '.');
		}
		if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $v)) {
			$this->ebBad("$label holds characters that cannot be stored.");
		}
		if (mb_strlen($v) > $max) {
			$this->ebBad("$label is " . mb_strlen($v) . " characters long; the limit is $max.");
		}

		return $v;
	}

	/** One line of plain text, no HTML. */
	protected function ebPlain(mixed $v, string $label, int $max = 255, bool $lines = false): string
	{
		$v = trim($this->ebString($v, $label, $max));
		if (preg_match('/[<>]/', $v)) {
			$this->ebBad("$label is plain text, without HTML; got " . $this->ebShow($v) . '.');
		}
		if (!$lines && preg_match('/[\r\n\t]/', $v)) {
			$this->ebBad("$label must be one line.");
		}

		return $v;
	}

	/** Hex, rgb() or rgba(): what EngageBox's colour picker keeps. It would empty a name such as red. */
	protected function ebColour(mixed $v, string $label): string
	{
		$v = is_string($v) ? trim($v) : $v;
		if ($v === 'transparent') {
			return 'rgba(0, 0, 0, 0)';
		}
		if (!is_string($v) || !preg_match('/^(#([0-9a-f]{3}|[0-9a-f]{6})|rgb\(\s*\d{1,3}(\s*,\s*\d{1,3}){2}\s*\)|rgba\(\s*\d{1,3}(\s*,\s*\d{1,3}){2}\s*,\s*(0|1|0?\.\d{1,4}|1\.0+)\s*\))$/i', $v)) {
			$this->ebBad("$label must be a colour written as #336699, rgba(0, 0, 0, 0.5) or transparent; got " . $this->ebShow($v) . '.');
		}

		return $v;
	}

	/**
	 * "500px", "80%", 500, "auto" → [value, unit].
	 *
	 * @param string[] $units the first one is used for a bare number
	 */
	protected function ebSize(mixed $v, string $label, array $units, bool $negative = false): array
	{
		if ($v === 'auto' && in_array('auto', $units, true)) {
			return ['', 'auto'];
		}
		$plain = array_values(array_diff($units, ['auto']));
		if ((is_int($v) || is_float($v) || is_string($v))
			&& preg_match('/^(' . ($negative ? '-?' : '') . '\d{1,6}(?:\.\d{1,3})?)\s*(' . implode('|', array_map('preg_quote', $plain)) . ')?$/i', trim((string) $v), $m)) {
			return [$m[1], strtolower($m[2] ?? '') ?: $plain[0]];
		}
		$this->ebBad("$label must be a size such as " . ($plain[0] === '%' ? '20%' : '30' . $plain[0]) . ' (units: ' . implode(', ', $units) . '); got ' . $this->ebShow($v) . '.');
	}

	/** An image or sound file that is already on the site, by its path from the site root. */
	protected function ebFile(mixed $v, string $label, array $extensions): string
	{
		$v = ltrim(trim($this->ebString($v, $label, 255)), '/');
		$v = (string) preg_replace('/#joomlaImage:.*$/', '', $v);
		if (!preg_match('#^(images|media|files)/(?!.*(\.\.|//))[^<>"\'()\\\\{}?\#%]+\.(' . implode('|', $extensions) . ')$#iu', $v)) {
			$this->ebBad("$label must be the path of a file on this site, such as images/offer." . $extensions[0] . ' (' . implode(', ', $extensions) . '); got ' . $this->ebShow($v) . '.');
		}
		if (!is_file(JPATH_ROOT . '/' . $v)) {
			$this->ebBad("$label: there is no file " . $this->ebShow($v) . ' on this site. Upload it first (upload_media).');
		}

		return $v;
	}

	/** A web address or a path on this site. Script addresses are refused. */
	protected function ebUrl(mixed $v, string $label, bool $external = true): string
	{
		$v = trim($this->ebString($v, $label, 2000));
		$ok = !preg_match('/[\s<>"\'\\\\`{}]/', $v) && (
			preg_match('#^https?://[^/]+#i', $v)
			|| preg_match('#^(mailto|tel):[^/]#i', $v)
			|| (preg_match('#^(/(?!/)|index\.php|\#|\?)#', $v) || preg_match('#^[a-z0-9][a-z0-9._/-]*([?\#].*)?$#i', $v))
		);
		if (!$ok || (!$external && preg_match('#^(mailto|tel):#i', $v))) {
			$this->ebBad("$label must be a web address (https://…) or a path on this site, with special characters URL-encoded; got " . $this->ebShow($v) . '.');
		}

		return $v;
	}

	/** @return int[] */
	protected function ebIds(mixed $v, string $label = 'ids', int $max = 200): array
	{
		if (!is_array($v) || $v === [] || !array_is_list($v)) {
			$this->ebBad("$label must be a list of popup ids, for example [3, 5].");
		}
		if (count($v) > $max) {
			$this->ebBad("$label holds " . count($v) . " ids; the limit is $max at a time.");
		}

		return array_values(array_unique(array_map(fn ($id) => $this->ebInt($id, "$label (each id)", 1), $v)));
	}

	protected function ebRequireConfirm(array $arguments, string $what): void
	{
		if (array_key_exists('confirm', $arguments)) {
			$this->ebBool($arguments['confirm'], 'confirm');
		}
		if (($arguments['confirm'] ?? false) !== true) {
			throw new McpException(-32602, 'Nothing was changed yet. ' . $what . ' Send the same call with confirm: true to go ahead.');
		}
	}

	protected function ebConfirmSchema(string $what): array
	{
		return ['type' => 'boolean', 'description' => "true to go ahead. Without it the tool only says $what."];
	}
}
