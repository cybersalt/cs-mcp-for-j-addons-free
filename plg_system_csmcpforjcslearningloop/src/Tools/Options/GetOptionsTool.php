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

final class GetOptionsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use OptionsSupportTrait;

	public function getName(): string { return 'get_cslearningloop_options'; }

	public function getDescription(): string
	{
		return 'Every CS Learning Loop option with its current value, grouped by Options tab: Topics & Articles (page '
			. 'title, image width, what each article card shows, article sort order, Save Order button), Quiz (heading, default '
			. 'pass mark, Save Quiz Results, Show Correct Answers: off = learners see only their score), Styling (theme, dark mode, '
			. 'colours, width, answer layout, Custom CSS), Quiz Builder and Support (address, URL, label). Also the '
			. 'values the setup wizard stored. With include_schema: each option\'s type, allowed values, range and default.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'include_schema' => ['type' => 'boolean', 'description' => 'Also return type, allowed values, min/max and default per option. Default false.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->cslRefuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'view');

		$schema  = $this->cslBool($arguments, 'include_schema', false);
		$fields  = $this->cslConfigFields();
		$stored  = $this->cslStoredParams()->toArray();
		$options = [];
		$types   = [];

		foreach ($fields as $name => $field) {
			$options[$field['fieldset']][$name] = \array_key_exists($name, $stored) ? $stored[$name] : $field['default'];

			if ($schema) {
				$types[$name] = array_filter([
					'tab'     => $field['fieldset'],
					'type'    => $field['type'],
					'default' => $field['default'],
					'options' => $field['options'] ?: null,
					'min'     => $field['min'],
					'max'     => $field['max'],
				], static fn ($v): bool => $v !== null);
			}
		}

		$wizard = [];

		foreach (self::CSL_WIZARD_KEYS as $key) {
			$wizard[$key] = $stored[$key] ?? null;
		}

		$out = [
			'options'            => $options,
			'defaults_in_force'  => array_keys(array_diff_key($fields, $stored)),
			'setup_wizard'       => $wizard,
			'note'               => 'Permissions are not an option here: use core list_component_permissions / set_component_permission for com_cslearningloop.',
		];

		if ($schema) {
			$out['schema'] = $types;
		}

		return ToolResult::json($out);
	}
}
