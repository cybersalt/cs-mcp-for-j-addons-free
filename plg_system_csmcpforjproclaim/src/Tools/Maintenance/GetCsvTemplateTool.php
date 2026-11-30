<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/**
 * Admin Center → CSV Import → Download template: CwmcsvimportHelper::
 * generateTemplate() (csvTemplateXHR), plus the columns the importer reads.
 */
final class GetCsvTemplateTool extends AbstractTool
{
	use ProclaimBootTrait;
	use CsvImportSupport;

	public function getName(): string { return 'get_proclaim_csv_template'; }

	public function getDescription(): string
	{
		return 'Get Proclaim\'s CSV import template (a header row and one example message) and the columns the importer '
			. 'understands, with the header names it recognises for each. Fill it in and pass it to '
			. 'import_proclaim_messages_csv. Super Users only, like Proclaim\'s CSV Import tab.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// csvTemplateXHR is a CwmadminController task: global core.admin.
		$this->pcRequireSuperUser($actor, 'Proclaim\'s CSV import');

		$columns = [];

		foreach ($this->csvFields() as $field => $info) {
			$columns[] = ['field' => $field, 'label' => $info['label'], 'header_names' => $info['aliases']];
		}

		return ToolResult::json([
			'template_csv' => \CWM\Component\Proclaim\Administrator\Helper\CwmcsvimportHelper::generateTemplate(),
			'columns'      => $columns,
			'notes'        => [
				'Only the title is required; a missing date becomes today.',
				'Teachers, series, locations, types and topics are matched by name (case-insensitive) and created when missing if auto_create is on.',
				'Several teachers or scriptures: separate with ";". Several topics: separate with ",".',
			],
		]);
	}
}
