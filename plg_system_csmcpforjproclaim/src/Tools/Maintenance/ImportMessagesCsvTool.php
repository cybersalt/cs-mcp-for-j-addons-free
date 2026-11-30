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
use CWM\Component\Proclaim\Administrator\Helper\CwmcsvimportHelper;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Admin Center → CSV Import. The browser parses the file and maps columns
 * (csv-import.es6.js); csvImportBatchXHR then hands rows, mappings and settings
 * to CwmcsvimportHelper::processBatch(). This tool does the browser's part in
 * PHP and calls the same helper, in batches of 10 like the screen.
 */
final class ImportMessagesCsvTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MaintenanceSupport;
	use CsvImportSupport;

	private const MAX_ROWS = 500;

	public function getName(): string { return 'import_proclaim_messages_csv'; }

	public function getDescription(): string
	{
		return 'Import Proclaim messages from CSV text, like Administration → CSV Import. The header row is mapped to fields '
			. 'automatically (Title, Date, Teacher, Series, Location, Type, Scripture, Topics, Introduction, Body, Number, '
			. 'Published...; see get_proclaim_csv_template) or by mappings. Without confirm it returns how each row would be '
			. 'read, which rows are duplicates (same title and date) and which teachers, series, locations, types and topics '
			. 'would be created; confirm: true imports them and returns the new message ids. Up to 500 rows per call. '
			. 'Super Users only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'csv'                => ['type' => 'string', 'description' => 'The CSV text, header row first (unless has_header is false).'],
				'has_header'         => ['type' => 'boolean', 'default' => true],
				'delimiter'          => ['type' => 'string', 'enum' => [',', ';', 'tab', '|'], 'description' => 'Default: guessed from the first lines.'],
				'mappings'           => ['type' => 'object', 'description' => 'Optional: {"<header name or 0-based column number>": "<field or ignore>"}, overriding the automatic mapping. Fields as listed by get_proclaim_csv_template.'],
				'auto_create'        => ['type' => 'boolean', 'default' => true, 'description' => 'Create teachers, series, locations, types and topics that do not exist yet.'],
				'default_published'  => ['type' => 'integer', 'enum' => [1, 0], 'default' => 1, 'description' => 'State for rows without a Published column.'],
				'duplicate_handling' => ['type' => 'string', 'enum' => ['skip', 'update', 'create'], 'default' => 'skip', 'description' => 'A row whose title and date match an existing message: skip it, update that message, or create another.'],
				'confirm'            => $this->mtConfirmProperty('import the rows'),
			],
			'required'             => ['csv'],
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
		// csvImportBatchXHR is a CwmadminController task (global core.admin); it creates messages, so Create on messages too.
		$this->pcRequireSuperUser($actor, 'Importing messages from CSV');
		$this->pcRequireCreate($actor, 'message', 'message');

		$delimiter = ['tab' => "\t", ',' => ',', ';' => ';', '|' => '|'][(string) ($arguments['delimiter'] ?? '')] ?? '';
		$rows      = $this->csvRows((string) ($arguments['csv'] ?? ''), $delimiter);
		$hasHeader = ($arguments['has_header'] ?? true) !== false;
		$header    = $hasHeader ? (array) array_shift($rows) : [];
		$mappings  = $hasHeader ? $this->csvAutoMap($header) : [];
		$fields    = array_keys($this->csvFields());

		foreach ((array) ($arguments['mappings'] ?? []) as $column => $field) {
			$index = is_numeric($column) ? (int) $column : array_search(strtolower(trim((string) $column)), array_map(static fn ($h) => strtolower(trim((string) $h)), $header), true);

			if ($index === false || $index < 0) {
				throw new \InvalidArgumentException('mappings: there is no column "' . $column . '" in the header row.');
			}

			if ($field !== 'ignore' && !\in_array($field, $fields, true)) {
				throw new \InvalidArgumentException('mappings: "' . $field . '" is not a field. Use one of ' . implode(', ', $fields) . ', or ignore.');
			}

			if ($field === 'ignore') {
				unset($mappings[$index]);
			} else {
				$mappings[$index] = $field;
			}
		}

		if ($rows === []) {
			throw new \InvalidArgumentException('The CSV has no data rows.');
		}

		if (\count($rows) > self::MAX_ROWS) {
			throw new \InvalidArgumentException('The CSV has ' . \count($rows) . ' rows; import at most ' . self::MAX_ROWS . ' per call.');
		}

		if (!\in_array('studytitle', $mappings, true)) {
			throw new \InvalidArgumentException('No column is mapped to the title (studytitle). Name a column Title, or pass mappings.');
		}

		$settings = [
			'auto_create'        => ($arguments['auto_create'] ?? true) !== false,
			'default_published'  => (int) ($arguments['default_published'] ?? 1) === 0 ? 0 : 1,
			'duplicate_handling' => \in_array($arguments['duplicate_handling'] ?? 'skip', ['skip', 'update', 'create'], true) ? (string) ($arguments['duplicate_handling'] ?? 'skip') : 'skip',
		];

		$preview = $this->preview($rows, $mappings, $settings);

		if (!$this->mtConfirmed($arguments)) {
			return ToolResult::json([
				'preview'      => true,
				'mapping'      => array_combine(array_map(static fn ($i) => (string) ($header[$i] ?? 'column ' . $i), array_keys($mappings)), array_values($mappings)),
				'unmapped'     => array_values(array_diff_key($header, $mappings)),
				'settings'     => $settings,
				'rows'         => \count($rows),
				'row_preview'  => \array_slice($preview['rows'], 0, 50),
				'would_create' => $preview['create'],
				'note'         => 'Nothing was imported. Call again with confirm: true (same csv and settings) to import.',
			]);
		}

		$maxBefore = (int) $this->db->setQuery(
			$this->db->getQuery(true)->select('MAX(' . $this->db->quoteName('id') . ')')->from($this->db->quoteName('#__bsms_studies'))
		)->loadResult();

		CwmcsvimportHelper::resetState();

		$imported = 0;
		$skipped  = 0;
		$errors   = [];
		$created  = [];

		// csv-import.es6.js BATCH_SIZE = 10; row numbers continue across batches.
		foreach (array_chunk($rows, 10, true) as $batch) {
			$result    = CwmcsvimportHelper::processBatch($batch, $mappings, $settings);
			$imported += (int) $result['imported'];
			$skipped  += (int) $result['skipped'];
			$created   = $result['auto_created'] ?? $created;

			foreach ((array) $result['errors'] as $error) {
				$errors[] = ['row' => (int) $error['row'] + ($hasHeader ? 2 : 1), 'field' => $error['field'] ?? '', 'message' => $error['message'] ?? ''];
			}
		}

		$new = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'studytitle']))
				->from($this->db->quoteName('#__bsms_studies'))
				->where($this->db->quoteName('id') . ' > :max')
				->bind(':max', $maxBefore, ParameterType::INTEGER)
				->order($this->db->quoteName('id'))
		)->loadAssocList();

		foreach ($new ?: [] as $row) {
			$this->pcLog('ADDED', (string) $row['studytitle'], 'message', (int) $row['id']);
		}

		if ($settings['duplicate_handling'] === 'update') {
			foreach ($preview['duplicates'] as $id => $title) {
				$this->pcLog('UPDATED', $title, 'message', $id);
			}
		}

		return ToolResult::json([
			'imported'          => $imported,
			'skipped'           => $skipped,
			'errors'            => $errors,
			'new_message_ids'   => array_map('intval', array_column($new ?: [], 'id')),
			'updated_message_ids' => $settings['duplicate_handling'] === 'update' ? array_keys($preview['duplicates']) : [],
			'auto_created'      => array_map(static fn (array $c): array => ['type' => $c['type'] ?? '', 'name' => $c['name'] ?? '', 'id' => (int) ($c['id'] ?? 0)], (array) $created),
			'next'              => 'get_proclaim_message shows an imported message.',
		]);
	}

	/** How each row reads, without writing anything (lookups only: auto-create off). */
	private function preview(array $rows, array $mappings, array $settings): array
	{
		CwmcsvimportHelper::resetState();

		$out        = [];
		$create     = [];
		$duplicates = [];
		$line       = 1;

		foreach ($rows as $row) {
			$line++;
			$data = [];

			foreach ($mappings as $index => $field) {
				if (isset($row[$index])) {
					$data[$field] = trim($row[$index]);
				}
			}

			$title = $data['studytitle'] ?? '';
			$date  = CwmcsvimportHelper::parseDate($data['studydate'] ?? null) ?? date('Y-m-d');
			$entry = ['row' => $line, 'title' => $title, 'date' => $date, 'state' => $this->pcStateName(CwmcsvimportHelper::parsePublished($data['published'] ?? null, $settings['default_published']))];

			if ($title === '') {
				$entry['error'] = 'No title: this row will be reported as an error.';
				$out[]          = $entry;
				continue;
			}

			$dup = CwmcsvimportHelper::findDuplicate($title, $date);

			if ($dup > 0 && $settings['duplicate_handling'] !== 'create') {
				$entry['duplicate_of'] = $dup;
				$entry['action']       = $settings['duplicate_handling'] === 'skip' ? 'skip' : 'update message ' . $dup;

				if ($settings['duplicate_handling'] === 'update') {
					$duplicates[$dup] = $title;
				}
			} else {
				$entry['action'] = 'create';
			}

			$lookups = [
				'teacher'     => array_filter(array_map('trim', preg_split('/\s*;\s*/', (string) ($data['teacher'] ?? '')) ?: [])),
				'series'      => array_filter([trim((string) ($data['series'] ?? ''))]),
				'location'    => array_filter([trim((string) ($data['location'] ?? ''))]),
				'messagetype' => array_filter([trim((string) ($data['messagetype'] ?? ''))]),
				'topic'       => array_filter(array_map('trim', preg_split('/\s*,\s*/', (string) ($data['topics'] ?? '')) ?: [])),
			];

			foreach ($lookups as $kind => $names) {
				foreach ($names as $name) {
					$found = match ($kind) {
						'teacher'     => CwmcsvimportHelper::resolveOrCreateTeacher($name, false),
						'series'      => CwmcsvimportHelper::resolveOrCreateSeries($name, false),
						'location'    => CwmcsvimportHelper::findLocationByName($name),
						'messagetype' => CwmcsvimportHelper::resolveOrCreateMessageType($name, false),
						'topic'       => CwmcsvimportHelper::resolveOrCreateTopic($name, false),
					};

					if ($found > 0) {
						$entry[$kind][] = ['name' => $name, 'id' => $found];
					} else {
						$entry[$kind][]                = ['name' => $name, 'id' => null, 'note' => $settings['auto_create'] ? 'will be created' : 'not found, left empty'];
						$create[$kind][strtolower($name)] = $name;
					}
				}
			}

			$out[] = $entry;
		}

		CwmcsvimportHelper::resetState();

		return [
			'rows'       => $out,
			'create'     => $settings['auto_create'] ? array_map('array_values', $create) : [],
			'duplicates' => $duplicates,
		];
	}
}
