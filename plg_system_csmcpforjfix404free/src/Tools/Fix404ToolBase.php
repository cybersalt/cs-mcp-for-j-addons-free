<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every Fix 404 Error Links tool: refuses unknown arguments and a missing or
 * switched-off component, then checks the account's permissions, then works.
 *
 * This file and the three Fix404*Trait files are the same in the free and the Pro
 * add-on, apart from the namespace and the package name. Change both.
 */
abstract class Fix404ToolBase extends AbstractTool
{
	use Fix404StoreTrait;
	use Fix404RulesTrait;
	use Fix404SettingsTrait;

	/** Permissions on com_fix404errorlinks the tool needs on top of core.manage. */
	protected const NEEDS = [];

	/** Tools that also answer when the component is missing or switched off. */
	protected const ALWAYS = false;

	/** Tools for features Web357 sells in the Pro edition. */
	protected const NEEDS_PRO = false;

	/** For AI apps: delete, overwrite (replaces what is stored), or empty (adds or switches). */
	protected const HINT = '';

	private const PRO_HINT = ' needs the Pro edition of Fix 404 Error Links and the MCP for Fix 404 Error Links Pro add-on.';

	private ?User $fxActor = null;

	public function getCategory(): string
	{
		return 'fix404';
	}

	final public function getMcpAnnotations(): array
	{
		$reads = $this->getRequiredPermission() !== 'write';

		return [
			'readOnlyHint'    => $reads,
			'destructiveHint' => !$reads && static::HINT !== '',
			'idempotentHint'  => $reads || !str_starts_with($this->getName(), 'create_'),
			'openWorldHint'   => false,
		];
	}

	final protected function run(array $arguments, User $actor): ToolResult
	{
		try {
			return $this->fxRun($arguments, $actor);
		} catch (McpException $e) {
			$limits = $this->fxLimited(true);
			throw $limits === [] ? $e : new McpException($e->getCode(), rtrim($e->getMessage()) . ' Not checked: ' . implode(' ', $limits), $e->getData());
		}
	}

	/** An answer, with what could not be checked for it. */
	protected function fxAnswer(array $answer): ToolResult
	{
		$limits = $this->fxLimited();

		return ToolResult::json($answer + ($limits !== [] ? ['not_checked' => $limits] : []));
	}

	private function fxRun(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->fxActor = $actor;

		if ($this->fxComponent() === null) {
			if (static::ALWAYS) {
				return $this->handle($arguments, $actor);
			}
			throw new McpException(-32001, 'Fix 404 Error Links (com_fix404errorlinks, by Web357) is not installed on this site.');
		}
		$this->fxRequire('core.manage');
		if (!static::ALWAYS) {
			if ((int) $this->fxComponent()['enabled'] !== 1) {
				throw new McpException(-32001, 'The Fix 404 Error Links component is switched off on this site. Switch it on under System → Manage → Extensions first.');
			}
			if (static::NEEDS_PRO && $this->fxVariant() === 'unknown') {
				throw new McpException(-32001, 'This needs the Pro edition of Fix 404 Error Links, and which edition this site has could not be read from the extension\'s manifest. Nothing was changed. Installing the extension again restores that file.');
			}
			if (static::NEEDS_PRO && !$this->fxIsPro()) {
				throw new McpException(-32001, 'This needs the Pro edition of Fix 404 Error Links; this site has the free edition. Nothing was changed.');
			}
			$this->fxRequireTables();
			foreach (static::NEEDS as $action) {
				$this->fxRequire($action);
			}
		}

		return $this->handle($arguments, $actor);
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;

	protected function fxMay(string $action, string $asset = 'com_fix404errorlinks'): bool
	{
		return $this->fxActor !== null && (bool) $this->fxActor->authorise($action, $asset);
	}

	protected function fxRequire(string $action, string $asset = 'com_fix404errorlinks'): void
	{
		if (!$this->fxMay($action, $asset)) {
			throw new McpException(-32002, 'Not allowed. The account this AI app acts for lacks the "' . $action . '" permission on ' . $asset . '.'
				. ($this->getRequiredPermission() === 'write' ? ' Nothing was changed.' : ''));
		}
	}

	protected function fxActor(): User
	{
		return $this->fxActor ?? throw new McpException(-32002, 'Not allowed.');
	}

	// --------------------------------------------------------------- arguments

	/** The tool's input properties; $required lists the ones it needs. */
	protected function fxSchema(array $properties, array $required = []): array
	{
		$schema = [
			'type'                 => 'object',
			'properties'           => $properties === [] ? new \stdClass() : $properties,
			'additionalProperties' => false,
		];
		if ($required !== []) {
			$schema['required'] = $required;
		}

		return $schema;
	}

	protected function fxBad(string $message): McpException
	{
		return new McpException(-32602, ($this->getRequiredPermission() === 'write' ? 'Nothing was changed. ' : '') . $message);
	}

	/** A true/false argument; null when it is left out. */
	protected function fxBool(array $arguments, string $key): ?bool
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];

		return is_bool($value) ? $value : throw $this->fxBad($key . ' must be true or false.');
	}

	/** A whole number; null when it is left out. */
	protected function fxInt(array $arguments, string $key, int $min, int $max): ?int
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (is_string($value) && preg_match('/^-?\d{1,18}$/D', $value)) {
			$value = (int) $value;
		}
		if (!is_int($value) || $value < $min || $value > $max) {
			throw $this->fxBad($key . ' must be a whole number' . ($max === PHP_INT_MAX ? ' of ' . $min . ' or more.' : ' from ' . $min . ' to ' . $max . '.'));
		}

		return $value;
	}

	/** Text; null when it is left out. */
	protected function fxText(array $arguments, string $key, int $max): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_string($value)) {
			throw $this->fxBad($key . ' must be text.');
		}
		if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
			throw $this->fxBad($key . ' has characters that are not plain text.');
		}
		if (mb_strlen($value) > $max) {
			throw $this->fxBad($key . ' is longer than ' . $max . ' characters.');
		}

		return $value;
	}

	/** One of a list of words; null when it is left out. */
	protected function fxChoice(array $arguments, string $key, array $allowed, array $pro = []): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_string($value) || !in_array($value, $allowed, true)) {
			throw $this->fxBad($key . ' must be one of: ' . implode(', ', $allowed) . '.' . (is_string($value) && in_array($value, $pro, true) ? ' ' . $value . self::PRO_HINT : ''));
		}

		return $value;
	}

	/** @return int[] a list of ids, each once */
	protected function fxIds(array $arguments, string $key = 'ids', int $max = 500): array
	{
		$value = $arguments[$key] ?? null;
		if (!is_array($value) || !array_is_list($value) || $value === []) {
			throw $this->fxBad($key . ' must be a list of ids.');
		}
		if (count($value) > $max) {
			throw $this->fxBad($key . ' can hold ' . $max . ' ids at most.');
		}
		$ids = [];
		foreach ($value as $id) {
			$ids[] = $this->fxInt(['id' => $id], 'id', 1, 4294967295);
		}

		return array_values(array_unique($ids));
	}

	/** @return array{0: int, 1: int} limit and offset */
	protected function fxPage(array $arguments, int $default = 30, int $max = 200): array
	{
		return [$this->fxInt($arguments, 'limit', 1, $max) ?? $default, $this->fxInt($arguments, 'offset', 0, PHP_INT_MAX) ?? 0];
	}

	protected function fxConfirmed(array $arguments): bool
	{
		return $this->fxBool($arguments, 'confirm') === true;
	}

	/** Text from the site in a message: quoted, on one line, not too long. */
	protected function fxShow(string $text): string
	{
		$text = (string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return mb_strlen($text) > 120 ? mb_substr($text, 0, 120) . '…' : $text;
	}

	/** One line of CSV; cells a spreadsheet could take for a formula get a ' in front. */
	protected function fxCsv(array $lines, int &$guarded = 0): string
	{
		$h = fopen('php://temp', 'r+');
		foreach ($lines as $line) {
			fputcsv($h, array_map(static function ($cell) use (&$guarded): string {
				$cell = (string) $cell;
				if ($cell !== '' && !is_numeric($cell) && preg_match("/^'*[=+\\-@\\t\\r]/", $cell)) {
					$guarded++;

					return "'" . $cell;
				}

				return $cell;
			}, $line), ',', '"', '');
		}
		rewind($h);
		$csv = (string) stream_get_contents($h);
		fclose($h);

		return $csv;
	}
}
