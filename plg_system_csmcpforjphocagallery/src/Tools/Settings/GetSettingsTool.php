<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Settings;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class GetSettingsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use SettingsSupportTrait;

	public function getName(): string { return 'get_phocagallery_settings'; }

	public function getDescription(): string
	{
		return 'Phoca Gallery\'s Options (about 245 settings on its tabs: categories, category, detail, general, users, thumbnails): '
			. 'each with its label, current value (or the default when never saved), the allowed values of lists and which tab it '
			. 'is on. Filter by tab or a search in the name or label. API keys show only as set / not set.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'tab'    => ['type' => 'string', 'enum' => ['categories', 'category', 'detail', 'general', 'users', 'thumbnails']],
				'search' => ['type' => 'string'],
				'names'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only these settings.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor);

		$fields = $this->pgSettingFields();
		$params = $this->pgParams();
		$search = mb_strtolower(trim((string) ($arguments['search'] ?? '')));
		$names  = array_map('strval', (array) ($arguments['names'] ?? []));
		$out    = [];

		foreach ($fields as $name => $f) {
			if (!empty($arguments['tab']) && $f['tab'] !== $arguments['tab']) {
				continue;
			}

			if ($names && !\in_array($name, $names, true)) {
				continue;
			}

			if ($search !== '' && !str_contains(mb_strtolower($name . ' ' . $f['label']), $search)) {
				continue;
			}

			$saved = $params->exists($name);
			$value = $saved ? $params->get($name) : $f['default'];

			if (\in_array($name, self::$PG_SECRET_SETTINGS, true)) {
				$value = trim((string) $value) !== '' ? '(set)' : '(not set)';
			}

			$entry = ['tab' => $f['tab'], 'label' => $f['label'], 'value' => $value, 'saved' => $saved];

			if ($f['options']) {
				$entry['options'] = $f['options'];
			}

			if ($f['multiple']) {
				$entry['multiple'] = true;
			}

			$out[$name] = $entry;
		}

		if ($names && ($unknown = array_values(array_diff($names, array_keys($fields))))) {
			return ToolResult::json(['settings' => $out, 'unknown' => $unknown]);
		}

		$unsaved = \count(array_filter($out, static fn (array $e): bool => !$e['saved']));

		return ToolResult::json([
			'count'    => \count($out),
			'settings' => $out,
			'note'     => $unsaved
				? 'saved: false = never saved; the value shown is the Options screen\'s default. Until Phoca Gallery\'s Options are saved once, some of its code uses its own fallbacks instead (e.g. thumbnail sizes 128x96 / 256x192 / 640x480); saving any setting here stores only that setting.'
				: null,
		]);
	}
}
