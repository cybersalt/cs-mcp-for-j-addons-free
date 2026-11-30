<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance;

\defined('_JEXEC') or die;

/**
 * The CSV columns Proclaim's importer understands, and its header
 * auto-detection, copied from build/media_source/js/csv-import.es6.js
 * (COLUMN_ALIASES / FIELD_LABELS), which does the mapping in the browser.
 */
trait CsvImportSupport
{
	protected function csvFields(): array
	{
		return [
			'studytitle'       => ['label' => 'Title (required)', 'aliases' => ['title', 'message title', 'sermon title', 'study title', 'message', 'sermon', 'name']],
			'studydate'        => ['label' => 'Date', 'aliases' => ['date', 'message date', 'sermon date', 'study date']],
			'teacher'          => ['label' => 'Teacher (several separated by ;)', 'aliases' => ['teacher', 'speaker', 'pastor', 'preacher', 'minister']],
			'series'           => ['label' => 'Series', 'aliases' => ['series', 'message series', 'sermon series', 'study series']],
			'location'         => ['label' => 'Location', 'aliases' => ['location', 'venue', 'church', 'campus']],
			'messagetype'      => ['label' => 'Type', 'aliases' => ['type', 'message type', 'category', 'sermon type']],
			'scripture'        => ['label' => 'Scripture (several separated by ;)', 'aliases' => ['scripture', 'passage', 'reference', 'bible ref']],
			'topics'           => ['label' => 'Topics (separated by ,)', 'aliases' => ['topic', 'topics', 'tag', 'tags', 'keyword', 'keywords']],
			'studyintro'       => ['label' => 'Introduction', 'aliases' => ['intro', 'introduction', 'summary', 'description', 'excerpt']],
			'studytext'        => ['label' => 'Body', 'aliases' => ['body', 'text', 'content', 'notes', 'message text', 'message notes', 'study text', 'sermon notes', 'transcript']],
			'studynumber'      => ['label' => 'Number', 'aliases' => ['number', 'message number', 'study number', 'sermon number', '#']],
			'published'        => ['label' => 'Published (1/0, yes/no, published/unpublished/archived/trashed)', 'aliases' => ['published', 'status', 'state', 'active']],
			'thumbnailm'       => ['label' => 'Image', 'aliases' => ['image', 'thumbnail', 'photo', 'picture']],
			'created_by_alias' => ['label' => 'Author', 'aliases' => ['author', 'created by']],
			'language'         => ['label' => 'Language', 'aliases' => ['language', 'lang']],
		];
	}

	/**
	 * Column index => field, from the header row (the JS autoDetectMappings():
	 * a header equal to or containing an alias). Exact matches are tried first,
	 * so "Message Type" maps to Type rather than to Title via "message".
	 */
	protected function csvAutoMap(array $header): array
	{
		$map = [];

		foreach ($header as $index => $name) {
			$name = strtolower(trim((string) $name));

			foreach ([true, false] as $exact) {
				foreach ($this->csvFields() as $field => $info) {
					foreach ($info['aliases'] as $alias) {
						if ($exact ? $name === $alias : ($name !== '' && str_contains($name, $alias))) {
							$map[$index] = $field;
							continue 4;
						}
					}
				}
			}
		}

		return $map;
	}

	/** Rows of a CSV text; the delimiter is guessed from the first lines like the JS detectDelimiter(). */
	protected function csvRows(string $csv, string $delimiter = ''): array
	{
		// A UTF-8 BOM ("\u{FEFF}" literal, not hex escapes: JED Checker's JAMSS scan flags those).
		if (str_starts_with($csv, "\u{FEFF}")) {
			$csv = substr($csv, \strlen("\u{FEFF}"));
		}

		if ($delimiter === '') {
			$head      = implode("\n", \array_slice(preg_split('/\r?\n/', $csv) ?: [], 0, 5));
			$delimiter = ',';
			$best      = 0;

			foreach ([',', ';', "\t", '|'] as $candidate) {
				if (substr_count($head, $candidate) > $best) {
					$best      = substr_count($head, $candidate);
					$delimiter = $candidate;
				}
			}
		}

		$stream = fopen('php://temp', 'r+');
		fwrite($stream, $csv);
		rewind($stream);

		$rows = [];

		while (($row = fgetcsv($stream, null, $delimiter, '"', '\\')) !== false) {
			if ($row === [null] || $row === ['']) {
				continue;
			}

			$rows[] = array_map(static fn ($v): string => (string) $v, $row);
		}

		fclose($stream);

		return $rows;
	}
}
