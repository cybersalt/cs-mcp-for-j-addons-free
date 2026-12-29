<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;

/**
 * Checking arguments. A wrong value always stops the whole call: nothing is
 * changed to something close, and nothing is written.
 */
trait CodesnippetsValuesTrait
{
	protected function csNothing(): string
	{
		return $this->getRequiredPermission() === 'write' ? 'Nothing was saved. ' : '';
	}

	protected function csBad(string $message): never
	{
		throw new McpException(-32602, $this->csNothing() . $message);
	}

	/** Unknown names, and null, which could mean "leave it" or "empty it". */
	protected function csCheckArguments(array $arguments): void
	{
		$known   = array_keys((array) ($this->getInputSchema()['properties'] ?? []));
		$unknown = array_diff(array_map('strval', array_keys($arguments)), $known);
		if ($unknown !== []) {
			$this->csBad($this->getName() . ' has no argument named ' . $this->csShow(implode(', ', $unknown)) . '. Arguments: ' . ($known ? implode(', ', $known) : '(none)') . '.');
		}
		foreach ($arguments as $name => $value) {
			if ($value === null) {
				$this->csBad("$name is null. Leave it out to keep what is stored, or send the value it should have.");
			}
			if ($name === 'confirm') {
				$this->csBool($value, $name);
			}
		}
		foreach ((array) ($this->getInputSchema()['required'] ?? []) as $name) {
			if (!array_key_exists($name, $arguments)) {
				$this->csBad("$name is required.");
			}
		}
	}

	/** A value in a message: as JSON, so typed text cannot pass for the message itself. */
	protected function csShow(mixed $v): string
	{
		$s = (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return mb_strlen($s) > 160 ? mb_substr($s, 0, 157) . '…' . (is_string($v) ? '"' : '') : $s;
	}

	protected function csInt(mixed $v, string $label, int $min = 0, int $max = PHP_INT_MAX): int
	{
		if ((!is_int($v) && !(is_string($v) && preg_match('/^-?\d{1,18}\z/', $v))) || (int) $v < $min || (int) $v > $max) {
			$this->csBad("$label must be a whole number" . ($max === PHP_INT_MAX ? " of $min or more" : " from $min to $max") . '; got ' . $this->csShow($v) . '.');
		}

		return (int) $v;
	}

	protected function csBool(mixed $v, string $label): bool
	{
		if (!is_bool($v)) {
			$this->csBad("$label must be true or false; got " . $this->csShow($v) . '.');
		}

		return $v;
	}

	/** @param string[] $allowed */
	protected function csEnum(mixed $v, string $label, array $allowed, string $hint = ''): string
	{
		$v = is_int($v) ? (string) $v : $v;
		if (!is_string($v) || !in_array($v, array_map('strval', $allowed), true)) {
			$this->csBad("$label must be one of " . implode(', ', $allowed) . '; got ' . $this->csShow($v) . '.' . ($hint !== '' ? ' ' . $hint : ''));
		}

		return $v;
	}

	/** Any text: valid UTF-8, no control characters except line breaks and tabs. */
	protected function csString(mixed $v, string $label, int $max = 60000): string
	{
		if (!is_string($v)) {
			$this->csBad("$label must be text; got " . $this->csShow($v) . '.');
		}
		if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $v)) {
			$this->csBad("$label holds characters that cannot be stored.");
		}
		if (mb_strlen($v) > $max) {
			$this->csBad("$label is " . mb_strlen($v) . " characters long; the limit is $max.");
		}

		return $v;
	}

	/** One line of plain text, no HTML. */
	protected function csPlain(mixed $v, string $label, int $max = 255, bool $lines = false): string
	{
		$v = trim($this->csString($v, $label, $max));
		if (preg_match('/[<>]/', $v)) {
			$this->csBad("$label is plain text, without HTML; got " . $this->csShow($v) . '.');
		}
		if (!$lines && preg_match('/[\r\n\t]/', $v)) {
			$this->csBad("$label must be one line.");
		}

		return $v;
	}

	/** A web address or a path on this site. Script addresses are refused. */
	protected function csUrl(mixed $v, string $label, bool $external = true): string
	{
		$v = trim($this->csString($v, $label, 2000));
		$ok = !preg_match('/[\s<>"\'\\\\`{}]/', $v) && (
			preg_match('#^https?://[^/]+#i', $v)
			|| preg_match('#^(mailto|tel):[^/]#i', $v)
			|| (preg_match('#^(/(?!/)|index\.php|\#|\?)#', $v) || preg_match('#^[a-z0-9][a-z0-9._/-]*([?\#].*)?\z#i', $v))
		);
		if (!$ok || (!$external && preg_match('#^(mailto|tel):#i', $v))) {
			$this->csBad("$label must be a web address (https://…) or a path on this site, with special characters URL-encoded; got " . $this->csShow($v) . '.');
		}

		return $v;
	}

	/** @return int[] */
	protected function csIds(mixed $v, string $label = 'ids', int $max = 200): array
	{
		if (!is_array($v) || $v === [] || !array_is_list($v)) {
			$this->csBad("$label must be a list of snippet ids, for example [3, 5].");
		}
		if (count($v) > $max) {
			$this->csBad("$label holds " . count($v) . " ids; the limit is $max at a time.");
		}

		return array_values(array_unique(array_map(fn ($id) => $this->csInt($id, "$label (each id)", 1), $v)));
	}

	protected function csRequireConfirm(array $arguments, string $what): void
	{
		if (array_key_exists('confirm', $arguments)) {
			$this->csBool($arguments['confirm'], 'confirm');
		}
		if (($arguments['confirm'] ?? false) !== true) {
			throw new McpException(-32602, 'Nothing was changed yet. ' . $what . ' Send the same call with confirm: true to go ahead.');
		}
	}

	protected function csConfirmSchema(string $what): array
	{
		return ['type' => 'boolean', 'description' => "true to go ahead. Without it the tool only says $what."];
	}
}
