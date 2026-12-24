<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;

/**
 * Checking arguments. A wrong value always stops the whole call: nothing is
 * changed to something close, and nothing is written.
 */
trait GsdValuesTrait
{
	protected function gsNothing(): string
	{
		return $this->getRequiredPermission() === 'write' ? 'Nothing was saved. ' : '';
	}

	protected function gsBad(string $message): never
	{
		throw new McpException(-32602, $this->gsNothing() . $message);
	}

	/** Unknown names, and null, which could mean "leave it" or "empty it". */
	protected function gsCheckArguments(array $arguments): void
	{
		$known   = array_keys((array) ($this->getInputSchema()['properties'] ?? []));
		$unknown = array_diff(array_map('strval', array_keys($arguments)), $known);
		if ($unknown !== []) {
			$this->gsBad($this->getName() . ' has no argument named ' . $this->gsShow(implode(', ', $unknown)) . '. Arguments: ' . ($known ? implode(', ', $known) : '(none)') . '.');
		}
		foreach ($arguments as $name => $value) {
			if ($value === null) {
				$this->gsBad("$name is null. Leave it out to keep what is stored, or send the value it should have.");
			}
		}
		foreach ((array) ($this->getInputSchema()['required'] ?? []) as $name) {
			if (!array_key_exists($name, $arguments)) {
				$this->gsBad("$name is required.");
			}
		}
	}

	/** A value in a message: as JSON, so typed text cannot pass for the message itself. */
	protected function gsShow(mixed $v): string
	{
		$s = (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return mb_strlen($s) > 160 ? mb_substr($s, 0, 157) . '…' . (is_string($v) ? '"' : '') : $s;
	}

	protected function gsInt(mixed $v, string $label, int $min = 0, int $max = PHP_INT_MAX): int
	{
		if ((!is_int($v) && !(is_string($v) && preg_match('/^-?\d{1,18}\z/', $v))) || (int) $v < $min || (int) $v > $max) {
			$this->gsBad("$label must be a whole number" . ($max === PHP_INT_MAX ? " of $min or more" : " from $min to $max") . '; got ' . $this->gsShow($v) . '.');
		}

		return (int) $v;
	}

	protected function gsBool(mixed $v, string $label): bool
	{
		if (!is_bool($v)) {
			$this->gsBad("$label must be true or false; got " . $this->gsShow($v) . '.');
		}

		return $v;
	}

	/** @param string[] $allowed */
	protected function gsEnum(mixed $v, string $label, array $allowed, string $hint = ''): string
	{
		$v = is_int($v) ? (string) $v : $v;
		if (!is_string($v) || !in_array($v, array_map('strval', $allowed), true)) {
			$this->gsBad("$label must be one of " . implode(', ', $allowed) . '; got ' . $this->gsShow($v) . '.' . ($hint !== '' ? ' ' . $hint : ''));
		}

		return $v;
	}

	/** Any text: valid UTF-8, no control characters except line breaks and tabs. */
	protected function gsString(mixed $v, string $label, int $max = 60000): string
	{
		if (!is_string($v)) {
			$this->gsBad("$label must be text; got " . $this->gsShow($v) . '.');
		}
		if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $v)) {
			$this->gsBad("$label holds characters that cannot be stored.");
		}
		if (mb_strlen($v) > $max) {
			$this->gsBad("$label is " . mb_strlen($v) . " characters long; the limit is $max.");
		}

		return $v;
	}

	/** One line of plain text, no HTML. */
	protected function gsPlain(mixed $v, string $label, int $max = 255, bool $lines = false): string
	{
		$v = trim($this->gsString($v, $label, $max));
		if (preg_match('/[<>]/', $v)) {
			$this->gsBad("$label is plain text, without HTML; got " . $this->gsShow($v) . '.');
		}
		if (!$lines && preg_match('/[\r\n\t]/', $v)) {
			$this->gsBad("$label must be one line.");
		}

		return $v;
	}

	/** The colour of an item in the list: none, or what the form of this Joomla version offers. */
	protected function gsLabelColour(mixed $v, string $label): string
	{
		$v = is_string($v) ? strtolower(trim($v)) : $v;
		if ($v === '' || $v === 'none') {
			return 'none';
		}
		$offered = ['#049cdb', '#46a546', '#9d261d', '#ffc40d', '#f89406', '#c3325f', '#7a43b6', '#ffffff', '#999999', '#555555', '#000000'];
		if (version_compare(JVERSION, '6.0', '<')) {
			return $this->gsEnum($v, $label, [...$offered, 'none'], 'Joomla 5 offers only these.');
		}
		if (!is_string($v) || preg_match('/^#[0-9a-f]{6}\z/', $v) !== 1) {
			$this->gsBad("$label must be a colour such as #46a546, or none; got " . $this->gsShow($v) . '.');
		}

		return $v;
	}

	/** An image or sound file that is already on the site, by its path from the site root. */
	protected function gsFile(mixed $v, string $label, array $extensions): string
	{
		$v = ltrim(trim($this->gsString($v, $label, 255)), '/');
		$v = (string) preg_replace('/#joomlaImage:.*$/', '', $v);
		if (!preg_match('#^(images|media|files)/(?!.*(\.\.|//))[^<>"\'()\\\\{}?\#%]+\.(' . implode('|', $extensions) . ')\z#iu', $v)) {
			$this->gsBad("$label must be the path of a file on this site, such as images/offer." . $extensions[0] . ' (' . implode(', ', $extensions) . '); got ' . $this->gsShow($v) . '.');
		}
		if (!is_file(JPATH_ROOT . '/' . $v)) {
			$this->gsBad("$label: there is no file " . $this->gsShow($v) . ' on this site. Upload it first (upload_media).');
		}

		return $v;
	}

	/** A full web address. */
	protected function gsUrl(mixed $v, string $label): string
	{
		$v = trim($this->gsString($v, $label, 2000));
		if (preg_match('#^https?://[^/\s<>"\'\\\\`{}?\#@]+([/?\#][^\s<>"\'\\\\`{}]*)?\z#iu', $v) !== 1) {
			$this->gsBad("$label must be a full web address (https://…), with special characters URL-encoded; got " . $this->gsShow($v) . '.');
		}

		return $v;
	}

	protected function gsEmail(mixed $v, string $label): string
	{
		$v = trim($this->gsString($v, $label, 255));
		if (filter_var($v, FILTER_VALIDATE_EMAIL) === false || strpbrk($v, '{}') !== false) {
			$this->gsBad("$label must be an email address; got " . $this->gsShow($v) . '.');
		}

		return $v;
	}

	/** 2026-12-24, or with a time. Returns it as Y-m-d or Y-m-d H:i:s. */
	protected function gsDate(mixed $v, string $label, bool $time = true): string
	{
		$v = is_string($v) ? trim(str_replace('T', ' ', $v)) : $v;
		foreach ($time ? ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] : ['Y-m-d'] as $format) {
			$d = is_string($v) ? \DateTimeImmutable::createFromFormat('!' . $format, $v) : false;
			if ($d !== false && $d->format($format) === $v && (int) $d->format('Y') > 0) {
				return $d->format($time ? 'Y-m-d H:i:s' : 'Y-m-d');
			}
		}
		$this->gsBad("$label must be a date written as 2026-12-24" . ($time ? ' or 2026-12-24 18:30' : '') . '; got ' . $this->gsShow($v) . '.');
	}

	/** @return int[] */
	protected function gsIds(mixed $v, string $label = 'ids', int $max = 200): array
	{
		if (!is_array($v) || $v === [] || !array_is_list($v)) {
			$this->gsBad("$label must be a list of ids, for example [3, 5].");
		}
		if (count($v) > $max) {
			$this->gsBad("$label holds " . count($v) . " ids; the limit is $max at a time.");
		}

		return array_values(array_unique(array_map(fn ($id) => $this->gsInt($id, "$label (each id)", 1), $v)));
	}

	protected function gsRequireConfirm(array $arguments, string $what): void
	{
		if (array_key_exists('confirm', $arguments)) {
			$this->gsBool($arguments['confirm'], 'confirm');
		}
		if (($arguments['confirm'] ?? false) !== true) {
			throw new McpException(-32602, 'Nothing was changed yet. ' . $what . ' Send the same call with confirm: true to go ahead.');
		}
	}

	protected function gsConfirmSchema(string $what): array
	{
		return ['type' => 'boolean', 'description' => "true to go ahead. Without it the tool only says $what."];
	}
}
