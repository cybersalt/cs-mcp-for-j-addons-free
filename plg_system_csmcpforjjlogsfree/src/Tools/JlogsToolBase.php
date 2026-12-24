<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every JLogs tool: refuses unknown arguments and a missing or
 * switched-off component, then checks the account's permissions, then works.
 *
 * This file and the four Jlogs*Trait files are the same in the free and the Pro
 * add-on, apart from the namespace and the package name. Change both.
 */
abstract class JlogsToolBase extends AbstractTool
{
	use JlogsFilesTrait;
	use JlogsReaderTrait;
	use JlogsMaskTrait;
	use JlogsOptionsTrait;

	/** Permissions on com_jlogs the tool needs on top of core.manage. */
	protected const NEEDS = [];

	/** Tools that also answer when the component is missing or switched off. */
	protected const ALWAYS = false;

	/** Tools for features Web357 sells in the Pro edition. */
	protected const NEEDS_PRO = false;

	/** For AI apps: delete, overwrite (replaces what is stored), or empty (adds or switches). */
	protected const HINT = '';

	private ?User $jlActor = null;

	/** @var string[] what this call left out, said in every answer */
	private array $jlLimits = [];

	public function getCategory(): string
	{
		return 'jlogs';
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
		$this->jlLimits = [];

		return $this->jlRun($arguments, $actor);
	}

	/** Note something this call did not look at, once. */
	protected function jlLimit(string $text): void
	{
		$this->jlLimits[$text] = $text;
	}

	/** An answer, with what was left out of it. */
	protected function jlAnswer(array $answer): ToolResult
	{
		return ToolResult::json($answer + ($this->jlLimits !== [] ? ['not_checked' => array_values($this->jlLimits)] : []));
	}

	private function jlRun(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->jlActor = $actor;

		if ($this->jlComponent() === null) {
			if (static::ALWAYS) {
				return $this->handle($arguments, $actor);
			}
			throw new McpException(-32001, 'JLogs (com_jlogs, by Web357) is not installed on this site.');
		}
		$this->jlRequire('core.manage');
		if (!static::ALWAYS) {
			if ((int) $this->jlComponent()['enabled'] !== 1) {
				throw new McpException(-32001, 'The JLogs component is switched off on this site. Switch it on under System → Manage → Extensions first.');
			}
			if (static::NEEDS_PRO && $this->jlVariant() === 'unknown') {
				throw new McpException(-32001, 'This needs the Pro edition of JLogs, and which edition this site has could not be read from the extension\'s manifest. Nothing was changed. Installing the extension again restores that file.');
			}
			if (static::NEEDS_PRO && !$this->jlIsPro()) {
				throw new McpException(-32001, 'This needs the Pro edition of JLogs; this site has the free edition. Nothing was changed.');
			}
			foreach (static::NEEDS as $action) {
				$this->jlRequire($action);
			}
		}

		return $this->handle($arguments, $actor);
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;

	protected function jlMay(string $action, string $asset = 'com_jlogs'): bool
	{
		return $this->jlActor !== null && (bool) $this->jlActor->authorise($action, $asset);
	}

	protected function jlRequire(string $action, string $asset = 'com_jlogs'): void
	{
		if (!$this->jlMay($action, $asset)) {
			throw new McpException(-32002, 'Not allowed. The account this AI app acts for lacks the "' . $action . '" permission on ' . $asset . '.'
				. ($this->getRequiredPermission() === 'write' ? ' Nothing was changed.' : ''));
		}
	}

	// --------------------------------------------------------------- arguments

	/** The tool's input properties; $required lists the ones it needs. */
	protected function jlSchema(array $properties, array $required = []): array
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

	protected function jlBad(string $message): McpException
	{
		return new McpException(-32602, ($this->getRequiredPermission() === 'write' ? 'Nothing was changed. ' : '') . $message);
	}

	/** A true/false argument; null when it is left out. */
	protected function jlBool(array $arguments, string $key): ?bool
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];

		return is_bool($value) ? $value : throw $this->jlBad($key . ' must be true or false.');
	}

	/** A whole number; null when it is left out. */
	protected function jlInt(array $arguments, string $key, int $min, int $max): ?int
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (is_string($value) && preg_match('/^-?\d{1,18}$/D', $value)) {
			$value = (int) $value;
		}
		if (!is_int($value) || $value < $min || $value > $max) {
			throw $this->jlBad($key . ' must be a whole number' . ($max === PHP_INT_MAX ? ' of ' . $min . ' or more.' : ' from ' . $min . ' to ' . $max . '.'));
		}

		return $value;
	}

	/** Text; null when it is left out. */
	protected function jlText(array $arguments, string $key, int $max): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_string($value)) {
			throw $this->jlBad($key . ' must be text.');
		}
		if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
			throw $this->jlBad($key . ' has characters that are not plain text.');
		}
		if (mb_strlen($value) > $max) {
			throw $this->jlBad($key . ' is longer than ' . $max . ' characters.');
		}

		return $value;
	}

	/** One of a list of words; null when it is left out. */
	protected function jlChoice(array $arguments, string $key, array $allowed): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_string($value) || !in_array($value, $allowed, true)) {
			throw $this->jlBad($key . ' must be one of: ' . implode(', ', $allowed) . '.');
		}

		return $value;
	}

	/** @return array{0: int, 1: int} limit and offset */
	protected function jlPage(array $arguments, int $default = 30, int $max = 200): array
	{
		return [$this->jlInt($arguments, 'limit', 1, $max) ?? $default, $this->jlInt($arguments, 'offset', 0, PHP_INT_MAX) ?? 0];
	}

	protected function jlConfirmed(array $arguments): bool
	{
		return $this->jlBool($arguments, 'confirm') === true;
	}

	/** Text from the site in a message: quoted, on one line, not too long. */
	protected function jlShow(string $text): string
	{
		$text = (string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return mb_strlen($text) > 300 ? mb_substr($text, 0, 300) . '…' : $text;
	}
}
