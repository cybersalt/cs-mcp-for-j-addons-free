<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every Failed Login Attempts tool: refuses unknown arguments and a missing or
 * switched-off component, then checks the account's permissions, then works.
 *
 * This file and the five Failedlogins*Trait files are the same in the free and the Pro
 * add-on, apart from the namespace and the package name. Change both.
 */
abstract class FailedloginsToolBase extends AbstractTool
{
	use FailedloginsStoreTrait;
	use FailedloginsLogTrait;
	use FailedloginsBlocksTrait;
	use FailedloginsSettingsTrait;
	use FailedloginsReviewTrait;

	/** Permissions on com_failedloginattempts the tool needs on top of core.manage. */
	protected const NEEDS = [];

	/** Tools that also answer when the component is missing or switched off. */
	protected const ALWAYS = false;

	/** Tools for features Web357 sells in the Pro edition. */
	protected const NEEDS_PRO = false;

	private ?User $flActor = null;

	public function getCategory(): string
	{
		return 'failedlogins';
	}

	final public function getMcpAnnotations(): array
	{
		$reads = $this->getRequiredPermission() !== 'write';

		return [
			'readOnlyHint'    => $reads,
			// Every change here either removes something or decides who can sign in.
			'destructiveHint' => !$reads,
			'idempotentHint'  => $reads || preg_match('/^(block|run)_/', $this->getName()) !== 1,
			'openWorldHint'   => false,
		];
	}

	final protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->flActor = $actor;

		if ($this->flComponent() === null) {
			if (static::ALWAYS) {
				return $this->handle($arguments, $actor);
			}
			throw new McpException(-32001, 'Failed Login Attempts (com_failedloginattempts, by Web357) is not installed on this site.');
		}
		$this->flRequire('core.manage');
		if (!static::ALWAYS) {
			if ((int) $this->flComponent()['enabled'] !== 1) {
				throw new McpException(-32001, 'The Failed Login Attempts component is switched off on this site. Switch it on under System → Manage → Extensions first.');
			}
			if (static::NEEDS_PRO) {
				$this->flRequirePro();
			}
			$this->flRequireTables();
			foreach (static::NEEDS as $action) {
				$this->flRequire($action);
			}
		}
		// A confirm that is not true or false is refused even when the step needs no yes.
		$this->flBool($arguments, 'confirm');

		return $this->handle($arguments, $actor);
	}

	private function flRequirePro(): void
	{
		$edition = $this->flVariant();
		if ($edition === 'pro') {
			return;
		}
		throw new McpException(-32001, 'This needs the Pro edition of Failed Login Attempts. ' . ($edition === 'free'
			? 'This site has the free edition.' : 'The edition on this site could not be read from the component\'s manifest file.')
			. ($this->getRequiredPermission() === 'write' ? ' Nothing was changed.' : ''));
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;

	protected function flMay(string $action, string $asset = 'com_failedloginattempts'): bool
	{
		return $this->flActor !== null && (bool) $this->flActor->authorise($action, $asset);
	}

	protected function flRequire(string $action, string $asset = 'com_failedloginattempts'): void
	{
		if (!$this->flMay($action, $asset)) {
			throw new McpException(-32002, 'Not allowed. The account this AI app acts for lacks the "' . $action . '" permission on ' . $asset . '.'
				. ($this->getRequiredPermission() === 'write' ? ' Nothing was changed.' : ''));
		}
	}

	protected function flActor(): User
	{
		return $this->flActor ?? throw new McpException(-32002, 'Not allowed.');
	}

	// --------------------------------------------------------------- arguments

	/** The tool's input properties; $required lists the ones it needs. */
	protected function flSchema(array $properties, array $required = []): array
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

	protected function flBad(string $message): McpException
	{
		return new McpException(-32602, ($this->getRequiredPermission() === 'write' ? 'Nothing was changed. ' : '') . $message);
	}

	/** A true/false argument; null when it is left out. */
	protected function flBool(array $arguments, string $key): ?bool
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];

		return is_bool($value) ? $value : throw $this->flBad($key . ' must be true or false.');
	}

	/** A whole number; null when it is left out. */
	protected function flInt(array $arguments, string $key, int $min, int $max): ?int
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (is_string($value) && preg_match('/^-?\d{1,18}$/D', $value)) {
			$value = (int) $value;
		}
		if (!is_int($value) || $value < $min || $value > $max) {
			throw $this->flBad($key . ' must be a whole number' . ($max === PHP_INT_MAX ? ' of ' . $min . ' or more.' : ' from ' . $min . ' to ' . $max . '.'));
		}

		return $value;
	}

	/** Text; null when it is left out. */
	protected function flText(array $arguments, string $key, int $max): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_string($value)) {
			throw $this->flBad($key . ' must be text.');
		}
		if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
			throw $this->flBad($key . ' has characters that are not plain text.');
		}
		if (mb_strlen($value) > $max) {
			throw $this->flBad($key . ' is longer than ' . $max . ' characters.');
		}

		return $value;
	}

	/** One of a list of words; null when it is left out. */
	protected function flChoice(array $arguments, string $key, array $allowed): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_string($value) || !in_array($value, $allowed, true)) {
			throw $this->flBad($key . ' must be one of: ' . implode(', ', $allowed) . '.');
		}

		return $value;
	}

	/** @return int[] a list of ids, each once */
	protected function flIds(array $arguments, string $key = 'ids', int $max = 500): array
	{
		$value = $arguments[$key] ?? null;
		if (!is_array($value) || !array_is_list($value) || $value === []) {
			throw $this->flBad($key . ' must be a list of ids.');
		}
		if (count($value) > $max) {
			throw $this->flBad($key . ' can hold ' . $max . ' ids at most.');
		}
		$ids = [];
		foreach ($value as $id) {
			$ids[] = $this->flInt(['every id in ' . $key => $id], 'every id in ' . $key, 1, 4294967295);
		}

		return array_values(array_unique($ids));
	}

	/** @return array{0: int, 1: int} limit and offset */
	protected function flPage(array $arguments, int $default = 30, int $max = 200): array
	{
		return [$this->flInt($arguments, 'limit', 1, $max) ?? $default, $this->flInt($arguments, 'offset', 0, PHP_INT_MAX) ?? 0];
	}

	protected function flConfirmed(array $arguments): bool
	{
		return $this->flBool($arguments, 'confirm') === true;
	}

	/** The yes that a risky step needs; without it the step is refused with what it would do. */
	protected function flNeedConfirm(array $arguments, array $reasons): void
	{
		if ($reasons !== [] && !$this->flConfirmed($arguments)) {
			throw $this->flBad(implode(' ', array_unique($reasons)) . ' Send confirm: true to do it.');
		}
	}

	/** Text from the site in a message: quoted, on one line, not too long. */
	protected function flShow(string $text): string
	{
		$text = (string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return mb_strlen($text) > 120 ? mb_substr($text, 0, 120) . '…' : $text;
	}
}
