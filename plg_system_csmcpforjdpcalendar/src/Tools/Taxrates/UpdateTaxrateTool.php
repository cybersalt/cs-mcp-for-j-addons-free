<?php
/**
 * @package     MCP for DPCalendar
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjdpcalendar\Tools\Taxrates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjdpcalendar\Tools\DPCalendarBootTrait;
use Joomla\CMS\User\User;

final class UpdateTaxrateTool extends AbstractTool
{
	use DPCalendarBootTrait;

	public function getName(): string { return 'update_dpcalendar_taxrate'; }

	public function getDescription(): string
	{
		return 'Update one DPCalendar tax rate via TaxrateModel::save. Required: id. '
			. 'Any of: title, rate, inclusive, countries (array of country ids), '
			. 'state, publish_up, publish_down.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object', 'required' => ['id'],
			'properties' => [
				'force_checked_out' => $this->dpForceCheckedOutSchema(),
				'id' => ['type' => 'integer'],
				'title' => ['type' => 'string'],
				'rate' => ['type' => 'number'],
				'inclusive' => ['type' => 'integer', 'enum' => [0, 1]],
				'countries' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'state' => ['type' => 'integer', 'enum' => [0, 1, 2, -2]],
				'publish_up' => ['type' => 'string'],
				'publish_down' => ['type' => 'string'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->dpRequireAccess($actor, 'core.edit');
		$this->dpRequireEditStateFor($actor, $arguments, 'com_dpcalendar');

		$id = $this->requirePositiveInt($arguments, 'id');
		if ($this->dpcalendarAdminBase() === null) return $this->notInstalledError();
		if ($refused = $this->dpRefuseCheckedOut('dpcalendar_taxrates', $id, $actor, $arguments)) return $refused;

		$data = ['id' => $id];
		if (array_key_exists('title', $arguments)) $data['title'] = (string) $arguments['title'];
		if (array_key_exists('rate', $arguments))  $data['rate']  = (float) $arguments['rate'];
		foreach (['inclusive', 'state'] as $k) if (array_key_exists($k, $arguments)) $data[$k] = (int) $arguments[$k];
		foreach (['publish_up', 'publish_down'] as $k) if (array_key_exists($k, $arguments)) $data[$k] = (string) $arguments[$k];
		if (isset($arguments['countries']) && is_array($arguments['countries'])) $data['countries'] = array_map('intval', $arguments['countries']);
		if (count($data) === 1) return ToolResult::error('Nothing to update.');

		$data = $this->dpClean($data, []);
		if ($data instanceof ToolResult) return $data;

		$model = $this->getModel('com_dpcalendar', 'Taxrate');
		$out = $this->saveAdminModel($model, $data);
		$error = $this->dpModelError($model, $actor);
		if ($out['id'] <= 0) return ToolResult::error('Tax rate update failed: ' . ($error ?: 'no id returned'));
		return ToolResult::json(['ok' => true, 'id' => $out['id'], 'fields_updated' => array_keys($data), 'save_warnings' => $error ?: null]);
	}
}
