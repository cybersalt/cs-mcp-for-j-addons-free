<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Table\CwmtemplatecodeTable;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\Date\Date;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * CwmtemplatesController::templateImport(), from the JSON export_proclaim_template
 * returns instead of an uploaded SQL file (no SQL from the caller is run).
 * The same steps: each template code is added and renamed "<filename>_copy<id>",
 * then stored through CwmtemplatecodeTable so Proclaim writes its layout file;
 * the template is added, renamed "<title>_copy<id>", and its code params point
 * at the new files (unset when no file of that type came along).
 *
 * Proclaim asks Create on template code; template code is PHP the front end
 * runs (access.xml), so every template code write here is for Super Users.
 */
final class ImportTemplateTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;
	use TemplateTransferTrait;

	private const MAX_CODE_BYTES   = 524288;
	private const MAX_PARAMS_BYTES = 1048576;

	public function getName(): string { return 'import_proclaim_template'; }

	public function getDescription(): string
	{
		return 'Import a Proclaim template from export_proclaim_template\'s JSON (template + template_codes). Like Proclaim\'s '
			. 'Templates → Import: the template is added as "<title>_copy<id>", each template code file as '
			. '"<filename>_copy<id>" (Proclaim writes the PHP layout file), and the template is pointed at them. Nothing is '
			. 'overwritten. dry_run: true checks it and says what would be created; confirm: true imports. Super Users only '
			. '(template code is PHP the site runs). Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'template'       => [
					'type'       => 'object',
					'properties' => [
						'title'  => ['type' => 'string'],
						'type'   => ['type' => 'string', 'description' => 'e.g. tmplList.'],
						'params' => ['type' => 'object'],
					],
					'required'   => ['title', 'params'],
				],
				'template_codes' => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'param'        => ['type' => 'string'],
							'type'         => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7],
							'filename'     => ['type' => 'string'],
							'templatecode' => ['type' => 'string'],
						],
						'required'   => ['type', 'filename', 'templatecode'],
					],
				],
				'format'           => ['type' => 'string', 'description' => 'As exported (ignored).'],
				'version'          => ['type' => 'integer', 'description' => 'As exported (ignored).'],
				'proclaim_version' => ['type' => 'string', 'description' => 'As exported (ignored).'],
				'proclaim_sql'     => ['type' => 'string', 'description' => 'As exported (ignored: no SQL is run).'],
				'dry_run'          => ['type' => 'boolean'],
				'confirm'          => ['type' => 'boolean', 'description' => 'Required to import.'],
			],
			'required'             => ['template'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Importing a template (it writes template code, which is PHP)');
		$this->requireTemplateCodeAction($actor, 'core.create', 'Importing a template');
		$this->pcRequireCreate($actor, 'template', 'template');

		$tpl = $arguments['template'] ?? null;

		if (!\is_array($tpl) || !\is_array($tpl['params'] ?? null) || trim((string) ($tpl['title'] ?? '')) === '') {
			throw new McpException(-32602, 'template needs a title and a params object (as export_proclaim_template returns them). Nothing was imported.');
		}

		$paramsJson = (string) json_encode($tpl['params']);

		if (\strlen($paramsJson) > self::MAX_PARAMS_BYTES) {
			throw new McpException(-32602, 'template.params is larger than 1 MB. Nothing was imported.');
		}

		$codes = [];

		foreach (array_values((array) ($arguments['template_codes'] ?? [])) as $i => $code) {
			$type     = (int) ($code['type'] ?? 0);
			$filename = trim((string) ($code['filename'] ?? ''));
			$php      = (string) ($code['templatecode'] ?? '');

			if (!isset(CwmtemplatecodeTable::LAYOUT_DIRECTORIES[$type])) {
				throw new McpException(-32602, 'template_codes[' . $i . '].type must be 1 to 7. Nothing was imported.');
			}

			// The "_copy<id>" suffix keeps a valid name valid; an invalid one stays invalid.
			if (!CwmtemplatecodeTable::isValidLayoutFilename($filename . '_copy1')) {
				throw new McpException(-32602, 'template_codes[' . $i . '].filename "' . $filename . '" is not a layout name Proclaim accepts (letters, digits, dot, dash, underscore). Nothing was imported.');
			}

			if (\strlen($php) > self::MAX_CODE_BYTES) {
				throw new McpException(-32602, 'template_codes[' . $i . '] is larger than 512 KB. Nothing was imported.');
			}

			if (isset($codes[$type])) {
				throw new McpException(-32602, 'Two template codes of type ' . $type . '. A template uses one per type. Nothing was imported.');
			}

			$codes[$type] = ['filename' => $filename, 'templatecode' => $php];
		}

		$typeParam = array_flip(self::CODE_PARAMS);

		if (!empty($arguments['dry_run'])) {
			$plan = [];

			foreach ($codes as $type => $code) {
				$plan[] = ['type' => $type, 'param' => $typeParam[$type], 'filename' => $code['filename'] . '_copy<new id>',
					'file' => '[site root]/' . CwmtemplatecodeTable::LAYOUT_DIRECTORIES[$type] . '/default_' . $code['filename'] . '_copy<new id>.php'];
			}

			return ToolResult::json(['dry_run' => true, 'template_title' => trim((string) $tpl['title']) . '_copy<new id>',
				'template_codes' => $plan, 'next' => 'Call again with confirm: true to import.']);
		}

		$this->pcRequireConfirm($arguments, 'Importing adds a template and writes its template code files (PHP) to the site.');

		$db      = $this->db;
		$now     = (new Date())->toSql();
		$uid     = (int) $actor->id;
		$created = [];
		$names   = [];

		foreach ($codes as $type => $code) {
			// Step 1 of templateImport(): the row goes in as sent...
			$row = (object) ['type' => $type, 'templatecode' => $code['templatecode'], 'filename' => $code['filename'], 'published' => 1,
				'created' => $now, 'created_by' => $uid, 'modified' => $now, 'modified_by' => $uid, 'checked_out' => 0];
			$db->insertObject('#__bsms_templatecode', $row);
			$id = (int) $db->insertid();

			// ...then is renamed and stored through the table, which writes the layout file.
			$table = $this->bootComponent('com_proclaim')->getMVCFactory()->createTable('Cwmtemplatecode', 'Administrator');
			$table->load($id);
			$table->filename = $code['filename'] . '_copy' . $id;

			try {
				$ok = $table->check() && $table->store();
			} catch (\Throwable $e) {
				$ok = false;
			}

			if (!$ok) {
				$this->removeRow('#__bsms_templatecode', $id);

				throw new \RuntimeException('Proclaim could not write template code "' . $table->filename . '" (' . implode(' ', $this->pcTakeQueuedMessages())
					. '). ' . ($created === [] ? 'Nothing was imported.' : 'Already imported: ' . json_encode($created) . '.'));
			}

			$names[$type] = (string) $table->filename;
			$created[]    = ['template_code_id' => $id, 'type' => $type, 'filename' => $names[$type]];
			$this->pcLog('ADDED', $names[$type], 'templatecode', $id);
		}

		// The template, with its code params pointing at what was just written (others unset, as Proclaim does).
		$params = new Registry($tpl['params']);

		foreach (self::CODE_PARAMS as $param => $type) {
			$params->set($param, $names[$type] ?? null);
		}

		$table = $this->bootComponent('com_proclaim')->getMVCFactory()->createTable('Cwmtemplate', 'Administrator');
		$table->bind([
			'id'         => 0,
			'title'      => trim((string) $tpl['title']),
			'type'       => (string) ($tpl['type'] ?? 'tmplList'),
			'params'     => $params->toArray(),
			'published'  => 1,
			'access'     => 1,
			'created'    => $now,
			'created_by' => $uid,
		]);

		if (!$table->store()) {
			throw new \RuntimeException('Proclaim did not add the template. Template code already imported: ' . json_encode($created) . '.');
		}

		$tplId = (int) $table->id;
		$title = trim((string) $tpl['title']) . '_copy' . $tplId;
		$db->setQuery(
			$db->getQuery(true)
				->update($db->quoteName('#__bsms_templates'))
				->set($db->quoteName('title') . ' = :title')
				->where($db->quoteName('id') . ' = :id')
				->bind(':title', $title)
				->bind(':id', $tplId, ParameterType::INTEGER)
		)->execute();

		$this->pcLog('ADDED', $title, 'template', $tplId);

		$missing = [];

		foreach ($names as $type => $filename) {
			$path = CwmtemplatecodeTable::layoutPathForRecord($type, $filename);

			if ($path === null || !is_file($path)) {
				$missing[] = $filename;
			}
		}

		$out = ['ok' => $missing === [], 'template_id' => $tplId, 'title' => $title, 'template_codes' => $created];

		if ($missing !== []) {
			$out['warning'] = 'Layout file not found on disk for: ' . implode(', ', $missing) . '. check_proclaim_health checks this too.';
		}

		return ToolResult::json($out, $missing !== []);
	}

	private function removeRow(string $table, int $id): void
	{
		$db = $this->db;
		$db->setQuery(
			$db->getQuery(true)
				->delete($db->quoteName($table))
				->where($db->quoteName('id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->execute();
	}
}
