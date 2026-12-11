<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Options;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;

final class SetOptionsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use OptionsSupportTrait;

	public function getName(): string { return 'set_cslearningloop_options'; }

	public function getDescription(): string
	{
		return 'Change CS Learning Loop options (get_cslearningloop_options lists them; include_schema shows the allowed '
			. 'values). Pass only the options to change; null puts one back to its default. Checked against the installed Options '
			. 'form and saved through Joomla\'s own Options → Save, keeping every other stored value. dry_run shows the change '
			. 'without saving. Needs Options permission on CS Learning Loop.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'options' => ['type' => 'object', 'description' => 'Option name => new value (null = default). E.g. {"quiz_passing_score": 80, "quiz_show_answers": "0"}.'],
				'dry_run' => ['type' => 'boolean', 'description' => 'Show what would change without saving. Default false.'],
			],
			'required'             => ['options'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'options');

		$patch = $arguments['options'] ?? null;

		if (!\is_array($patch) || $patch === []) {
			throw new \InvalidArgumentException('options must be an object with at least one option to change.');
		}

		$fields = $this->cslConfigFields();
		$errors = [];
		$values = [];

		foreach ($patch as $key => $value) {
			$key = (string) $key;

			if ($key === 'rules') {
				$errors[] = 'rules: permissions are not an option here; use the core set_component_permission tool for com_cslearningloop.';
				continue;
			}

			if (\in_array($key, self::CSL_WIZARD_KEYS, true)) {
				$errors[] = $key . ': written by the setup wizard; use run_cslearningloop_setup_wizard.';
				continue;
			}

			if (!isset($fields[$key])) {
				$errors[] = $key . ': not a CS Learning Loop option. Known: ' . implode(', ', array_keys($fields)) . '.';
				continue;
			}

			if ($value === null) {
				$values[$key] = null;
				continue;
			}

			try {
				$values[$key] = $this->cslNormaliseOption($key, $fields[$key], $value);
			} catch (\InvalidArgumentException $e) {
				$errors[] = $key . ': ' . $e->getMessage();
			}
		}

		if ($errors !== []) {
			throw new \InvalidArgumentException('Refused, nothing was written: ' . implode(' | ', $errors));
		}

		return ToolResult::json(['ok' => true] + $this->cslSaveOptions($values, $this->cslBool($arguments, 'dry_run', false)));
	}
}
