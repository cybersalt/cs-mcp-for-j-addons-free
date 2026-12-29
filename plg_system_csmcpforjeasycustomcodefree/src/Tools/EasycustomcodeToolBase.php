<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Every Easy Custom Code tool: refuses unknown arguments, a missing component and an
 * account that is not a Super User, then works.
 *
 * This file and the four Easycustomcode*Trait files are the same in the free and the Pro
 * add-on, apart from the namespace and the package name. Change both.
 */
abstract class EasycustomcodeToolBase extends AbstractTool
{
	use EasycustomcodeStoreTrait;
	use EasycustomcodeCodeTrait;
	use EasycustomcodeRulesTrait;
	use EasycustomcodeImpactTrait;

	/** Tools that also answer when the component is not installed. */
	protected const ALWAYS = false;

	/** Tools that also work while the component is switched off: the codes keep running then. */
	protected const WHEN_OFF = false;

	/** Tools for features Web357 sells in the Pro edition. */
	protected const NEEDS_PRO = false;

	/** Writing tools that only add something. */
	protected const ADDS_ONLY = false;

	/** What to do after a stop while saving, when nobody knows how far it came. */
	protected const AFTER_STOP = 'It may be saved or not, or only in part. Before you repeat it, look with list_easycustomcode_assets, and run rebuild_easycustomcode_files, which writes CSS and JavaScript files that are missing.';

	/** What a call does when no step says something else. */
	protected const READING = 'reading and checking the codes';

	public function getCategory(): string
	{
		return 'easycustomcode';
	}

	final public function getMcpAnnotations(): array
	{
		$reads = $this->getRequiredPermission() !== 'write';

		return [
			'readOnlyHint'    => $reads,
			'destructiveHint' => !$reads && !static::ADDS_ONLY,
			'idempotentHint'  => $reads || preg_match('/^(create|import)_/', $this->getName()) !== 1,
			'openWorldHint'   => false,
		];
	}

	final protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->ecWatch(self::READING);
		try {
			return $this->ecCheckedRun($arguments, $actor);
		} finally {
			$this->ecWatchEnd();
		}
	}

	private function ecCheckedRun(array $arguments, User $actor): ToolResult
	{
		// The component's own screen asks the same: its codes run on the site.
		if (!$actor->authorise('core.admin')) {
			throw new McpException(-32002, 'Not allowed. Easy Custom Code is for Super Users only, and the account this AI app acts for is not one.' . $this->ecNothing());
		}
		if ($this->ecComponent() === null) {
			if (static::ALWAYS) {
				return $this->handle($arguments, $actor);
			}
			throw new McpException(-32001, 'Easy Custom Code (com_easycustomcode, by Web357) is not installed on this site.');
		}
		if (!static::ALWAYS) {
			if (!static::WHEN_OFF) {
				$this->ecRequireOn();
			}
			if (static::NEEDS_PRO) {
				$this->ecRequirePro();
			}
			$this->ecRequireTable();
			$this->ecTidyPreviews();
		}
		// A confirm that is not true or false is refused even when the step needs no yes.
		$this->ecBool($arguments, 'confirm');

		return $this->handle($arguments, $actor);
	}

	abstract protected function handle(array $arguments, User $actor): ToolResult;

	protected function ecRequireOn(): void
	{
		if ((int) $this->ecComponent()['enabled'] !== 1) {
			throw new McpException(-32001, 'The Easy Custom Code component is switched off on this site. Switch it on under System → Manage → Extensions first. Its codes keep running meanwhile; they can still be read, switched off and deleted.' . $this->ecNothing());
		}
	}

	private function ecRequirePro(): void
	{
		$edition = $this->ecEdition();
		if ($edition === 'pro') {
			if (!$this->ecLibrary()) {
				throw new McpException(-32001, 'The program files of Easy Custom Code are incomplete on this site. Install it again.' . $this->ecNothing());
			}

			return;
		}
		throw new McpException(-32001, 'This needs the Pro edition of Easy Custom Code. ' . ($edition === 'free'
			? 'This site has the free edition.' : 'The edition on this site could not be read.') . $this->ecNothing());
	}

	private function ecNothing(): string
	{
		return $this->getRequiredPermission() === 'write' ? ' Nothing was changed.' : '';
	}

	// --------------------------------------------------------------- arguments

	/** The tool's input properties; $required lists the ones it needs. */
	protected function ecSchema(array $properties, array $required = []): array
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

	protected function ecBad(string $message): McpException
	{
		return new McpException(-32602, ($this->getRequiredPermission() === 'write' ? 'Nothing was changed. ' : '') . $message);
	}

	/** A true/false argument; null when it is left out. */
	protected function ecBool(array $arguments, string $key): ?bool
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];

		return is_bool($value) ? $value : throw $this->ecBad($key . ' must be true or false.');
	}

	/** A whole number; null when it is left out. */
	protected function ecInt(array $arguments, string $key, int $min, int $max): ?int
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (is_string($value) && preg_match('/^\d{1,18}\z/', $value)) {
			$value = (int) $value;
		}
		if (!is_int($value) || $value < $min || $value > $max) {
			throw $this->ecBad($key . ' must be a whole number' . ($max >= 4294967295 ? ' of ' . $min . ' or more.' : ' from ' . $min . ' to ' . $max . '.'));
		}

		return $value;
	}

	protected function ecId(array $arguments, string $key = 'id'): int
	{
		return $this->ecInt($arguments, $key, 1, 4294967295) ?? throw $this->ecBad($key . ' is missing.');
	}

	/** One line of text; null when it is left out. */
	protected function ecLine(array $arguments, string $key, int $max): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $this->ecPlain($arguments[$key], $key);
		if (preg_match('/[\r\n\t]/', $value)) {
			throw $this->ecBad($key . ' must be one line of text.');
		}
		$value = trim($value);
		if (mb_strlen($value) > $max) {
			throw $this->ecBad($key . ' is longer than ' . $max . ' characters.');
		}

		return $value;
	}

	/** Text without control characters. The value is not repeated: codes can hold keys. */
	protected function ecPlain(mixed $value, string $label): string
	{
		if (!is_string($value)) {
			throw $this->ecBad($label . ' must be text.');
		}
		if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0E-\x1F\x7F]/', $value)) {
			throw $this->ecBad($label . ' has characters that are not plain text.');
		}

		return $value;
	}

	/** One of a list of words; null when it is left out. */
	protected function ecChoice(array $arguments, string $key, array $allowed): ?string
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_string($value) || !in_array($value, $allowed, true)) {
			throw $this->ecBad($key . ' must be one of: ' . implode(', ', $allowed) . '.');
		}

		return $value;
	}

	/** A list with every value once; null when it is left out. */
	protected function ecList(array $arguments, string $key, int $max): ?array
	{
		if (!array_key_exists($key, $arguments)) {
			return null;
		}
		$value = $arguments[$key];
		if (!is_array($value) || !array_is_list($value)) {
			throw $this->ecBad($key . ' must be a list.');
		}
		if (count($value) > $max) {
			throw $this->ecBad($key . ' can hold ' . $max . ' entries at most.');
		}

		return $value;
	}

	/** @return int[] a list of ids, each once */
	protected function ecIds(array $arguments, string $key = 'ids', int $max = 50): array
	{
		$ids = [];
		foreach ($this->ecList($arguments, $key, $max) ?? [] as $id) {
			$ids[] = $this->ecInt(['every id in ' . $key => $id], 'every id in ' . $key, 1, 4294967295);
		}

		return $ids === [] ? throw $this->ecBad($key . ' must be a list with at least one id.') : array_values(array_unique($ids));
	}

	/** The yes that a step needs; without it the step is refused with everything it would do. */
	protected function ecNeedConfirm(array $arguments, array $reasons): void
	{
		if ($reasons !== [] && $this->ecBool($arguments, 'confirm') !== true) {
			throw $this->ecBad('This needs a yes first. ' . implode(' ', array_unique($reasons)) . ' Send confirm: true to do it.');
		}
	}

	/** Text from the site in a message: quoted, on one line, not too long. */
	protected function ecShow(string $text, int $max = 100): string
	{
		$text = (string) json_encode(mb_strlen($text) > $max ? mb_substr($text, 0, $max) . '…' : $text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

		return $text;
	}
}
