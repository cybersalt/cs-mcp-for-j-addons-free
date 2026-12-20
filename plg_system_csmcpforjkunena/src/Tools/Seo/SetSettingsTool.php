<?php
/**
 * @package     MCP for CS Kunena SEO
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class SetSettingsTool extends AbstractTool
{
	use KunenaSeoSupportTrait;

	public function getName(): string { return 'set_kunena_seo_settings'; }

	public function getDescription(): string
	{
		return 'Change one or more CS Kunena SEO settings. Only the keys you pass change; null puts a setting back to its '
			. 'default. Values are checked against the installed plugin\'s own settings form: unknown keys, values outside '
			. 'a list, numbers out of range and bad addresses are refused and nothing is saved. Saving cleans Joomla\'s page '
			. 'cache so the next visitor gets the new head (a CDN or LiteSpeed cache is not touched). dry_run shows the '
			. 'change without saving. Needs the rights to manage and edit plugins. See get_kunena_seo_settings '
			. 'include_schema for the keys.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'settings' => ['type' => 'object', 'description' => 'Setting name => new value, e.g. {"jsonld_comments_max": 10, "force_https": 1}.'],
				'dry_run'  => ['type' => 'boolean', 'description' => 'Validate and show the change without saving.'],
			],
			'required'             => ['settings'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->ksRequireManage($actor);

		$this->refuseUnknownArguments($arguments);

		if ($error = $this->ksCheck()) {
			return $error;
		}

		$this->ksRequireEdit($actor);

		$patch = $arguments['settings'] ?? null;

		if (!\is_array($patch) || (array_is_list($patch) && $patch !== [])) {
			throw new \InvalidArgumentException('settings must be an object of setting => value.');
		}

		$stored  = $this->ksStoredParams();
		$checked = $this->ksValidatePatch($patch, $stored, $this->ksSchema());
		$dryRun  = !empty($arguments['dry_run']);

		if (!$dryRun && $checked['changed']) {
			$this->ksSave($checked['values']);
		}

		$after = $dryRun ? $checked['values'] : $this->ksStoredParams();

		return ToolResult::json([
			'ok'       => $dryRun || $checked['changed'] === [] || array_intersect_key($after, $checked['values']) == $checked['values'],
			'saved'    => !$dryRun && $checked['changed'] !== [],
			'dry_run'  => $dryRun,
			'changed'  => $checked['changed'],
			'warnings' => $checked['warnings'],
			'settings' => $this->ksSettingsView($after, $this->ksSchema(), false),
		]);
	}
}
