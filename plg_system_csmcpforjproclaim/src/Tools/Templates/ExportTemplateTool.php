<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmproclaimHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * CwmtemplatesController::templateExport() as JSON instead of a download:
 * the template's title, type and params, and every template code file its
 * params name. Also the SQL file Proclaim's own export writes, so it can be
 * imported through Proclaim's Templates screen.
 *
 * Gate: Proclaim asks Edit on template code ("exporting discloses template
 * code"); reading template code here also needs core.admin on Proclaim (see
 * the template code tools), so both.
 */
final class ExportTemplateTool extends AbstractTool
{
	use ProclaimBootTrait;
	use TemplateTransferTrait;

	public function getName(): string { return 'export_proclaim_template'; }

	public function getDescription(): string
	{
		return 'Export one Proclaim template with the template code files it uses, as JSON: template (title, type, params) and '
			. 'template_codes (type, filename, code). Pass the whole result to import_proclaim_template on another site. Also '
			. 'returns proclaim_sql, the same file Proclaim\'s own Export writes, for Proclaim\'s Templates → Import. Needs '
			. 'Configure ACL & Options (core.admin) and Edit on template code in Proclaim.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'id'       => ['type' => 'integer', 'description' => 'Template id.'],
				'with_sql' => ['type' => 'boolean', 'default' => true, 'description' => 'Include proclaim_sql.'],
			],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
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
		$this->pcRequireAdmin($actor, 'Exporting a template (it carries template code)');
		$this->requireTemplateCodeAction($actor, 'core.edit', 'Exporting a template');

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->pcRow('#__bsms_templates', $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim template with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $row, 'Template ' . $id);

		$params = new Registry((string) $row['params']);
		$codes  = [];

		foreach (self::CODE_PARAMS as $param => $type) {
			$filename = (string) $params->get($param, '');

			if ($filename === '' || $filename === '0') {
				continue;
			}

			// CwmtemplatesController::getTemplate(): looked up by filename.
			$code = $this->codeByFilename($filename);

			if ($code !== null) {
				$codes[] = ['param' => $param, 'type' => (int) $code['type'], 'filename' => (string) $code['filename'], 'templatecode' => (string) $code['templatecode']];
			}
		}

		$out = [
			'format'           => self::FORMAT,
			'version'          => 1,
			'proclaim_version' => CwmproclaimHelper::getVersion(),
			'template'         => ['title' => (string) $row['title'], 'type' => (string) $row['type'], 'params' => $params->toArray()],
			'template_codes'   => $codes,
		];

		if (($arguments['with_sql'] ?? true) !== false) {
			$out['proclaim_sql'] = $this->proclaimSql($row, $codes);
		}

		return ToolResult::json($out);
	}

	private function codeByFilename(string $filename): ?array
	{
		$db  = $this->db;
		$row = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['type', 'filename', 'templatecode']))
				->from($db->quoteName('#__bsms_templatecode'))
				->where($db->quoteName('filename') . ' = :f')
				->bind(':f', $filename),
			0,
			1
		)->loadAssoc();

		return \is_array($row) ? $row : null;
	}

	/** CwmtemplatesController::getExportSetting() / getTemplate(), the six page layouts it exports. */
	private function proclaimSql(array $row, array $codes): string
	{
		$db    = $this->db;
		$label = [1 => 'Sermons', 2 => 'Sermon', 3 => 'Teachers', 4 => 'Teacher', 5 => 'Seriesdisplays', 6 => 'SeriesDisplay'];
		$sql   = '';

		foreach ($codes as $code) {
			if (!isset($label[$code['type']])) {
				continue;
			}

			$sql .= "\n--\n-- " . $label[$code['type']] . "\n--"
				. "\n                        INSERT INTO `#__bsms_templatecode` SET `type` = " . $db->q((string) $code['type']) . ",\n"
				. '                        `templatecode` = ' . $db->q($code['templatecode']) . ",\n"
				. '                        `filename` = ' . $db->q($code['filename']) . ",\n"
				. '                        `published` = ' . $db->q('1') . ";\n                        ";
		}

		$sql .= "\n\n--\n-- Template Table\n--\n";
		$sql .= "\nINSERT INTO #__bsms_templates SET `type` = " . $db->q((string) $row['type']) . ',';
		$sql .= "\n`params` = " . $db->q((string) $row['params']) . ',';
		$sql .= "\n`title` = " . $db->q((string) $row['title']) . ';';
		$sql .= "\n-- --------------------------------------------------------\n\n";

		return $sql;
	}
}
