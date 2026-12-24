<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;

/**
 * Checking arguments. A wrong value always stops the whole call: nothing is
 * changed to something close, and nothing is written.
 */
trait AcfValuesTrait
{
	protected function acfNothing(): string
	{
		return $this->getRequiredPermission() === 'write' ? 'Nothing was saved. ' : '';
	}

	protected function acfBad(string $message): never
	{
		throw new McpException(-32602, $this->acfNothing() . $message);
	}

	/** Unknown names, and null, which could mean "leave it" or "empty it". */
	protected function acfCheckArguments(array $arguments): void
	{
		$known   = array_keys((array) ($this->getInputSchema()['properties'] ?? []));
		$unknown = array_diff(array_map('strval', array_keys($arguments)), $known);
		if ($unknown !== []) {
			$this->acfBad($this->getName() . ' has no argument named ' . $this->acfShow(implode(', ', $unknown)) . '. Arguments: ' . ($known ? implode(', ', $known) : '(none)') . '.');
		}
		foreach ($arguments as $name => $value) {
			if ($value === null) {
				$this->acfBad("$name is null. Leave it out to keep what is stored, or send the value it should have.");
			}
		}
		foreach ((array) ($this->getInputSchema()['required'] ?? []) as $name) {
			if (!array_key_exists($name, $arguments)) {
				$this->acfBad("$name is required.");
			}
		}
	}

	/** A value in a message: as JSON, so typed text cannot pass for the message itself. */
	protected function acfShow(mixed $v): string
	{
		$s = (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return mb_strlen($s) > 160 ? mb_substr($s, 0, 157) . '…' . (is_string($v) ? '"' : '') : $s;
	}

	protected function acfInt(mixed $v, string $label, int $min = 0, int $max = PHP_INT_MAX): int
	{
		if ((!is_int($v) && !(is_string($v) && preg_match('/^-?\d{1,18}$/D', $v))) || (int) $v < $min || (int) $v > $max) {
			$this->acfBad("$label must be a whole number" . ($max === PHP_INT_MAX ? " of $min or more" : " from $min to $max") . '; got ' . $this->acfShow($v) . '.');
		}

		return (int) $v;
	}

	protected function acfBool(mixed $v, string $label): bool
	{
		if (!is_bool($v)) {
			$this->acfBad("$label must be true or false; got " . $this->acfShow($v) . '.');
		}

		return $v;
	}

	/** @param string[] $allowed */
	protected function acfEnum(mixed $v, string $label, array $allowed, string $hint = ''): string
	{
		$v = is_int($v) ? (string) $v : $v;
		if (!is_string($v) || !in_array($v, array_map('strval', $allowed), true)) {
			$this->acfBad("$label must be one of " . implode(', ', $allowed) . '; got ' . $this->acfShow($v) . '.' . ($hint !== '' ? ' ' . $hint : ''));
		}

		return $v;
	}

	/** Any text: valid UTF-8, no control characters except line breaks and tabs. */
	protected function acfString(mixed $v, string $label, int $max = 60000): string
	{
		if (!is_string($v)) {
			$this->acfBad("$label must be text; got " . $this->acfShow($v) . '.');
		}
		if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $v)) {
			$this->acfBad("$label holds characters that cannot be stored.");
		}
		if (mb_strlen($v) > $max) {
			$this->acfBad("$label is " . mb_strlen($v) . " characters long; the limit is $max.");
		}

		return $v;
	}

	/** One line of plain text, no HTML. */
	protected function acfPlain(mixed $v, string $label, int $max = 255, bool $lines = false): string
	{
		$v = trim($this->acfString($v, $label, $max));
		if (preg_match('/[<>]/', $v)) {
			$this->acfBad("$label is plain text, without HTML; got " . $this->acfShow($v) . '.');
		}
		if (!$lines && preg_match('/[\r\n\t]/', $v)) {
			$this->acfBad("$label must be one line.");
		}

		return $v;
	}

	/** Hex, rgb() or rgba(): what the colour fields of the vendor's forms keep. */
	protected function acfColour(mixed $v, string $label): string
	{
		$v = is_string($v) ? trim($v) : $v;
		if ($v === 'transparent') {
			return 'rgba(0, 0, 0, 0)';
		}
		if (!is_string($v) || !preg_match('/^(#([0-9a-f]{3}|[0-9a-f]{6})|rgb\(\s*\d{1,3}(\s*,\s*\d{1,3}){2}\s*\)|rgba\(\s*\d{1,3}(\s*,\s*\d{1,3}){2}\s*,\s*(0|1|0?\.\d{1,4}|1\.0+)\s*\))$/iD', $v)) {
			$this->acfBad("$label must be a colour written as #336699, rgba(0, 0, 0, 0.5) or transparent; got " . $this->acfShow($v) . '.');
		}

		return $v;
	}

	/**
	 * "500px", "80%", 500, "auto" → [value, unit].
	 *
	 * @param string[] $units the first one is used for a bare number
	 */
	protected function acfSize(mixed $v, string $label, array $units, bool $negative = false): array
	{
		if ($v === 'auto' && in_array('auto', $units, true)) {
			return ['', 'auto'];
		}
		$plain = array_values(array_diff($units, ['auto']));
		if ((is_int($v) || is_float($v) || is_string($v))
			&& preg_match('/^(' . ($negative ? '-?' : '') . '\d{1,6}(?:\.\d{1,3})?)\s*(' . implode('|', array_map('preg_quote', $plain)) . ')?$/iD', trim((string) $v), $m)) {
			return [$m[1], strtolower($m[2] ?? '') ?: $plain[0]];
		}
		$this->acfBad("$label must be a size such as " . ($plain[0] === '%' ? '20%' : '30' . $plain[0]) . ' (units: ' . implode(', ', $units) . '); got ' . $this->acfShow($v) . '.');
	}

	/**
	 * A file that is already on the site, by its path from the site root, and only in
	 * the media folders, and one this account may see.
	 */
	protected function acfFile(mixed $v, string $label, array $extensions = [], bool $visible = true): string
	{
		$v = ltrim(str_replace('\\', '/', trim($this->acfString($v, $label, 255))), '/');
		$v = (string) preg_replace('/#joomlaImage:.*$/D', '', $v);
		if (!$this->acfInMediaFolder($v) || ($extensions !== [] && !in_array(strtolower(pathinfo($v, PATHINFO_EXTENSION)), $extensions, true))) {
			$this->acfBad("$label must be the path of a file in images, files or media on this site, such as images/offer." . ($extensions[0] ?? 'pdf') . ($extensions === [] ? '' : ' (' . implode(', ', $extensions) . ')') . '; got ' . $this->acfShow($v) . '.');
		}
		if (!is_file(JPATH_ROOT . '/' . $v) || ($visible && !$this->acfMayUseFile($v))) {
			$this->acfBad("$label: there is no file " . $this->acfShow($v) . ' on this site, or it belongs to an item the account this AI app acts for may not see. Upload a file first (upload_media).');
		}
		if (!$this->acfReallyInside($v)) {
			$this->acfBad("$label: " . $this->acfShow($v) . ' is a link to a place outside the media folders.');
		}

		return $v;
	}

	/** Plain path characters, no way up, no hidden file, and not one of Joomla's own folders under media. */
	protected function acfInMediaFolder(string $path): bool
	{
		return (bool) preg_match('#^(images|files|media)(/[^/<>"\'\\\\{}?\#%:*|\x00-\x1F]+)+$#uD', $path)
			&& !preg_match('#(^|/)\.#', $path)
			&& !preg_match('#^media/(com_|mod_|plg_|pkg_|tpl_|lib_|cache|layouts|legacy|system|templates|vendor|mailto)[^/]*(/|$)#i', $path);
	}

	/** The same after links have been followed. */
	protected function acfReallyInside(string $path): bool
	{
		$real = realpath(JPATH_ROOT . '/' . $path);
		if ($real === false) {
			return false;
		}
		foreach (['images', 'files', 'media'] as $dir) {
			$base = realpath(JPATH_ROOT . '/' . $dir);
			if ($base !== false && ($real === $base || str_starts_with($real, $base . DIRECTORY_SEPARATOR))) {
				return true;
			}
		}

		return false;
	}

	/** Text that ends up inside an HTML attribute as it is. */
	protected function acfAttribute(mixed $v, string $label, int $max = 255): string
	{
		$v = $this->acfPlain($v, $label, $max);
		if (preg_match('/["\'`{}]/', $v)) {
			$this->acfBad("$label cannot hold quotes or curly braces; got " . $this->acfShow($v) . '.');
		}

		return $v;
	}

	/** A web address or a path on this site. Script addresses are refused. */
	protected function acfUrl(mixed $v, string $label, bool $external = true): string
	{
		$v = trim($this->acfString($v, $label, 2000));
		$ok = !preg_match('/[\s<>"\'\\\\`{}]/', $v) && (
			preg_match('#^https?://[^/]+#i', $v)
			|| preg_match('#^(mailto|tel):[^/]#i', $v)
			|| (preg_match('#^(/(?!/)|index\.php|\#|\?)#', $v) || preg_match('#^[a-z0-9][a-z0-9._/-]*([?\#].*)?$#iD', $v))
		);
		if (!$ok || (!$external && preg_match('#^(mailto|tel):#i', $v))) {
			$this->acfBad("$label must be a web address (https://…) or a path on this site, with special characters URL-encoded; got " . $this->acfShow($v) . '.');
		}

		return $v;
	}

	/** @return int[] */
	protected function acfIds(mixed $v, string $label = 'ids', int $max = 200): array
	{
		if (!is_array($v) || $v === [] || !array_is_list($v)) {
			$this->acfBad("$label must be a list of ids, for example [3, 5].");
		}
		if (count($v) > $max) {
			$this->acfBad("$label holds " . count($v) . " ids; the limit is $max at a time.");
		}

		return array_values(array_unique(array_map(fn ($id) => $this->acfInt($id, "$label (each id)", 1), $v)));
	}

	protected function acfRequireConfirm(array $arguments, string $what): void
	{
		if (array_key_exists('confirm', $arguments)) {
			$this->acfBool($arguments['confirm'], 'confirm');
		}
		if (($arguments['confirm'] ?? false) !== true) {
			throw new McpException(-32602, 'Nothing was changed yet. ' . $what . ' Send the same call with confirm: true to go ahead.');
		}
	}

	/** Reasons to ask first, collected while a call is checked. */
	protected array $acfQuestions = [];

	protected function acfAsk(string $why): void
	{
		if (!in_array($why, $this->acfQuestions, true)) {
			$this->acfQuestions[] = $why;
		}
	}

	/** Asks for everything at once; after the checks, before anything is written. */
	protected function acfAskAll(array $arguments): void
	{
		if (array_key_exists('confirm', $arguments)) {
			$this->acfBool($arguments['confirm'], 'confirm');
		}
		if ($this->acfQuestions !== []) {
			$this->acfRequireConfirm($arguments, implode(' ', $this->acfQuestions));
		}
	}

	/** "1 image", "3 images". */
	protected function acfCount(int $n, string $one, string $many = ''): string
	{
		return $n . ' ' . ($n === 1 ? $one : ($many ?: $one . 's'));
	}

	/** Up to ten names, as typed text. */
	protected function acfNames(array $names): string
	{
		$names = array_values($names);

		return implode(', ', array_map(fn ($n) => $this->acfShow(is_string($n) ? mb_substr($n, 0, 60) : $n), array_slice($names, 0, 10))) . (count($names) > 10 ? ' and ' . (count($names) - 10) . ' more' : '');
	}

	protected function acfConfirmSchema(string $what): array
	{
		return ['type' => 'boolean', 'description' => "true to go ahead. Without it the tool only says $what."];
	}
}
