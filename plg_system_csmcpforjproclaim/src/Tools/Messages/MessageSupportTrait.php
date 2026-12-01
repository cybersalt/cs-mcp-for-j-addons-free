<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmscriptureHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmstudyteacherHelper;
use CWM\Component\Proclaim\Administrator\Helper\Cwmtranslated;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * What the message tools share: a message's related records (teachers,
 * scriptures, topics, media files) read the way Proclaim's own model reads
 * them, and written the way Proclaim's REST API hands them to
 * CwmmessageModel::save() (SermonsController::preprocessSaveData()).
 *
 * CwmmessageModel::save() treats a missing scriptures/teachers/topics key as
 * "leave alone" and a present one as "replace all". So null (or leaving the
 * key out) keeps them, and [] removes them all.
 */
trait MessageSupportTrait
{
	/** The caller's lists, normalised, kept for afterValidate(). */
	private array $msgRelations = [];

	/**
	 * SermonsController::preprocessSaveData(): plain JSON lists become the
	 * keyed subform shape (scriptures0, teachers0, ...), image defaults to ''.
	 */
	protected function msgPreprocess(array $data, ?array $row): array
	{
		$this->msgRelations = [];

		foreach (['scriptures', 'teachers', 'topics'] as $key) {
			if (!\array_key_exists($key, $data)) {
				continue;
			}

			if ($data[$key] === null) {
				unset($data[$key]);
				continue;
			}

			if (!\is_array($data[$key]) || !array_is_list($data[$key])) {
				throw new McpException(-32602, $key . ' must be a JSON list ([] removes them all; leave it out to keep them). Nothing was saved.');
			}

			$data[$key] = match ($key) {
				'scriptures' => $this->msgNormaliseScriptures($data[$key]),
				'teachers'   => $this->msgNormaliseTeachers($data[$key]),
				'topics'     => $this->msgNormaliseTopics($data[$key]),
			};

			$this->msgRelations[$key] = $data[$key];
		}

		// SermonsController: "Default image to empty string to prevent null error in model save".
		if (!isset($data['image'])) {
			$data['image'] = '';
		}

		// The column has no default; the form's language list starts with "*" (All),
		// which is what the admin screen submits and what save() assumes ("?? '*'").
		if ($row === null && (string) ($data['language'] ?? '') === '') {
			$data['language'] = '*';
		}

		return $data;
	}

	/** Put back what the form's filter changed or dropped: these keys are ours, already checked. */
	protected function msgAfterValidate(array $valid): array
	{
		foreach ($this->msgRelations as $key => $value) {
			$valid[$key] = $value;
		}

		return $valid;
	}

	/** "Romans 8:28-39", or {"reference_text": "...", "bible_version": "kjv"}. */
	private function msgNormaliseScriptures(array $list): array
	{
		$out = [];

		foreach ($list as $i => $item) {
			if (\is_string($item)) {
				$item = ['reference_text' => $item];
			}

			if (!\is_array($item) || !isset($item['reference_text']) || !\is_string($item['reference_text'])) {
				throw new McpException(-32602, 'scriptures[' . $i . '] must be a reference string ("Romans 8:28-39") or {"reference_text": "...", "bible_version": "..."}. Nothing was saved.');
			}

			$unknown = array_diff(array_keys($item), ['reference_text', 'bible_version']);

			if ($unknown !== []) {
				throw new McpException(-32602, 'scriptures[' . $i . '] has unknown key ' . implode(', ', $unknown) . '. Use reference_text and bible_version. Nothing was saved.');
			}

			$text = trim($item['reference_text']);

			if ($text === '') {
				continue;
			}

			$out['scriptures' . \count($out)] = [
				'reference_text' => $text,
				'bible_version'  => preg_replace('/[^A-Za-z0-9_.\-]/', '', (string) ($item['bible_version'] ?? '')),
			];
		}

		return $out;
	}

	/** Teacher ids (or {"teacher_id": n}); each must exist. First = primary teacher. */
	private function msgNormaliseTeachers(array $list): array
	{
		$ids = [];

		foreach ($list as $i => $item) {
			$id = \is_array($item) ? ($item['teacher_id'] ?? null) : $item;

			if (!is_numeric($id) || (int) $id <= 0) {
				throw new McpException(-32602, 'teachers[' . $i . '] must be a teacher id (list_proclaim_teachers). Nothing was saved.');
			}

			$ids[] = (int) $id;
		}

		$ids = array_values(array_unique($ids));

		if ($ids !== []) {
			$found = $this->db->setQuery(
				$this->db->getQuery(true)
					->select($this->db->quoteName('id'))
					->from($this->db->quoteName('#__bsms_teachers'))
					->whereIn($this->db->quoteName('id'), $ids)
			)->loadColumn() ?: [];

			$missing = array_diff($ids, array_map('intval', $found));

			if ($missing !== []) {
				throw new McpException(-32602, 'No Proclaim teacher with id ' . implode(', ', $missing) . '. Nothing was saved.');
			}
		}

		$out = [];

		foreach ($ids as $n => $id) {
			$out['teachers' . $n] = ['teacher_id' => $id];
		}

		return $out;
	}

	/**
	 * Topic ids, or topic names: CwmmessageModel::saveTopics() matches a name
	 * to an existing topic (case-insensitive) and creates it when there is none,
	 * as Proclaim's tag field does. [] becomes "0", which saveTopics() turns
	 * into "no topics" (an empty value would make it auto-match from the text).
	 */
	private function msgNormaliseTopics(array $list): string
	{
		$tags = [];

		foreach ($list as $i => $item) {
			if (\is_int($item) || (\is_string($item) && ctype_digit($item))) {
				if ((int) $item <= 0) {
					throw new McpException(-32602, 'topics[' . $i . '] is not a topic id. Nothing was saved.');
				}

				$tags[] = (string) (int) $item;
				continue;
			}

			if (!\is_string($item) || trim($item) === '') {
				throw new McpException(-32602, 'topics[' . $i . '] must be a topic id or a topic name. Nothing was saved.');
			}

			if (str_contains($item, ',')) {
				throw new McpException(-32602, 'topics[' . $i . '] contains a comma, which Proclaim\'s topic field uses as a separator. Nothing was saved.');
			}

			$name = trim(strip_tags($item));

			// The tag field shows translated names and submits ids. A name typed
			// here is matched the same way, so "Rain" finds JBS_TOP_RAIN instead of
			// saveTopics() creating a second "Rain" (findTopicIdByText() compares
			// the raw topic_text only).
			$tags[] = (string) ($this->msgTopicIdByName($name) ?: $name);
		}

		return $tags === [] ? '0' : implode(',', array_unique($tags));
	}

	/** Topic id whose translated name (or raw text) is $name, case-insensitive; 0 if none. */
	protected function msgTopicIdByName(string $name): int
	{
		static $map = null;

		if ($map === null) {
			$map  = [];
			$rows = $this->db->setQuery(
				$this->db->getQuery(true)
					->select($this->db->quoteName(['id', 'topic_text']))
					->select($this->db->quoteName('params', 'topic_params'))
					->from($this->db->quoteName('#__bsms_topics'))
					->where($this->db->quoteName('published') . ' >= 0')
					->order($this->db->quoteName('id') . ' ASC')
			)->loadObjectList() ?: [];

			foreach ($rows as $topic) {
				foreach ([(string) $topic->topic_text, (string) Cwmtranslated::getTopicItemTranslated($topic)] as $label) {
					$key = mb_strtolower(trim($label));

					if ($key !== '' && !isset($map[$key])) {
						$map[$key] = (int) $topic->id;
					}
				}
			}
		}

		return $map[mb_strtolower($name)] ?? 0;
	}

	/** Teachers, scriptures, topics, media files and the names of series/type/location. */
	protected function msgDecorate(array $shape, array $row, User $actor): array
	{
		$id = (int) $row['id'];
		$db = $this->db;

		$shape['teachers'] = [];

		foreach (CwmstudyteacherHelper::getTeachersForStudy($id) as $t) {
			$shape['teachers'][] = ['id' => (int) $t->teacher_id, 'name' => (string) ($t->teachername ?? $this->msgName('#__bsms_teachers', 'teachername', (int) $t->teacher_id))];
		}

		CwmscriptureHelper::resetScriptureCache($id);
		$shape['scriptures'] = [];

		foreach (CwmscriptureHelper::getScripturesForStudy($id) as $ref) {
			$shape['scriptures'][] = $this->msgScriptureShape($ref);
		}

		$shape['topics'] = $this->msgTopics($id);

		$shape['series_name']       = $this->msgName('#__bsms_series', 'series_text', (int) ($row['series_id'] ?? 0));
		$shape['message_type_name'] = ($n = $this->msgName('#__bsms_message_type', 'message_type', (int) ($row['messagetype'] ?? 0))) !== null ? Text::_($n) : null;
		$shape['location_name']     = $this->msgName('#__bsms_locations', 'location_text', (int) ($row['location_id'] ?? 0));

		$query = $db->getQuery(true)
			->select($db->quoteName(['m.id', 'm.server_id', 'm.params', 'm.published', 'm.access', 'm.createdate', 'm.plays', 'm.downloads', 'm.ordering', 'm.language']))
			->select($db->quoteName(['s.server_name', 's.type'], ['server_name', 'server_type']))
			->from($db->quoteName('#__bsms_mediafiles', 'm'))
			->join('LEFT', $db->quoteName('#__bsms_servers', 's'), $db->quoteName('s.id') . ' = ' . $db->quoteName('m.server_id'))
			->where($db->quoteName('m.study_id') . ' = :sid')
			->whereIn($db->quoteName('m.published'), $this->pcSeesAllStates($actor) ? [0, 1, 2] : [1, 2])
			->bind(':sid', $id, ParameterType::INTEGER)
			->order($db->quoteName('m.ordering') . ' ASC, ' . $db->quoteName('m.createdate') . ' DESC');

		// CwmmessageModel::getMediaFiles() lists them all; a non-Super-User sees only their access levels.
		if (!$actor->authorise('core.admin')) {
			$query->whereIn($db->quoteName('m.access'), $actor->getAuthorisedViewLevels());
		}

		$shape['media_files'] = [];

		foreach ($db->setQuery($query)->loadAssocList() ?: [] as $m) {
			$params = new Registry($m['params'] ?: '{}');

			$shape['media_files'][] = [
				'id'          => (int) $m['id'],
				'server_id'   => (int) $m['server_id'],
				'server_name' => $m['server_name'],
				'server_type' => $m['server_type'],
				'filename'    => (string) $params->get('filename', ''),
				'mime_type'   => (string) $params->get('mime_type', ''),
				'state'       => $this->pcStateName((int) $m['published']),
				'access'      => (int) $m['access'],
				'createdate'  => $m['createdate'],
				'plays'       => (int) $m['plays'],
				'downloads'   => (int) $m['downloads'],
			];
		}

		return $shape;
	}

	/** One reference with the readable text Proclaim would show. */
	protected function msgScriptureShape(object $ref): array
	{
		$readable = $ref->booknumber > 0
			? CwmscriptureHelper::formatReference($ref->booknumber, $ref->chapterBegin, $ref->verseBegin, $ref->chapterEnd, $ref->verseEnd)
			: '';

		return [
			'reference'      => $readable !== '' ? $readable : $ref->referenceText,
			'reference_text' => $ref->referenceText,
			'book'           => $ref->booknumber > 0 ? CwmscriptureHelper::getBookName($ref->booknumber) : null,
			'booknumber'     => $ref->booknumber,
			'chapter_begin'  => $ref->chapterBegin,
			'verse_begin'    => $ref->verseBegin,
			'chapter_end'    => $ref->chapterEnd,
			'verse_end'      => $ref->verseEnd,
			'bible_version'  => $ref->bibleVersion,
			'parsed'         => $ref->booknumber > 0,
		];
	}

	/** Topics with translated names (Cwmtranslated, as CwmmessageModel::getTopics() does). */
	protected function msgTopics(int $studyId): array
	{
		$db  = $this->db;
		$out = [];

		$rows = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['t.id', 't.topic_text']))
				->select($db->quoteName('t.params', 'topic_params'))
				->from($db->quoteName('#__bsms_studytopics', 'st'))
				->join('INNER', $db->quoteName('#__bsms_topics', 't'), $db->quoteName('t.id') . ' = ' . $db->quoteName('st.topic_id'))
				->where($db->quoteName('st.study_id') . ' = :sid')
				->bind(':sid', $studyId, ParameterType::INTEGER)
		)->loadObjectList() ?: [];

		foreach ($rows as $topic) {
			$out[] = ['id' => (int) $topic->id, 'name' => (string) Cwmtranslated::getTopicItemTranslated($topic)];
		}

		return $out;
	}

	/**
	 * "Romans 8", "Rom 8:28-39", "1 John" or "Psalms 23-24" through Proclaim's
	 * own parser (CwmscriptureHelper::parseReference(), then getBookNumber()
	 * for a book on its own). Returns [booknumber, chapter_begin|null,
	 * chapter_end|null, readable label].
	 */
	protected function msgParseScripture(string $text): array
	{
		$text = trim($text);
		$ref  = $text !== '' ? CwmscriptureHelper::parseReference($text) : null;

		if ($ref !== null && $ref->booknumber > 0) {
			return [
				$ref->booknumber,
				$ref->chapterBegin > 0 ? $ref->chapterBegin : null,
				$ref->chapterEnd > 0 ? $ref->chapterEnd : null,
				CwmscriptureHelper::formatReference($ref->booknumber, $ref->chapterBegin, 0, $ref->chapterEnd, 0),
			];
		}

		$book = $text !== '' ? CwmscriptureHelper::getBookNumber($text) : 0;

		if ($book > 0) {
			return [$book, null, null, CwmscriptureHelper::getBookName($book)];
		}

		throw new \InvalidArgumentException('Proclaim could not read "' . $text . '" as a Bible reference. Use a book name or '
			. 'abbreviation, optionally with chapters: "Romans", "Rom 8", "Romans 8-9", "1 Cor 13:4-7".');
	}

	/**
	 * The site model's book filter (CwmsermonsModel::referenceExists()): one of
	 * the message's references is in that book, and inside the chapter range.
	 */
	protected function msgScriptureExists(int $book, ?int $from, ?int $to): string
	{
		$db  = $this->db;
		$sub = $db->getQuery(true)
			->select('1')
			->from($db->quoteName('#__bsms_study_scriptures', 'mcpbf'))
			->where($db->quoteName('mcpbf.study_id') . ' = ' . $db->quoteName('study.id'))
			->where($db->quoteName('mcpbf.booknumber') . ' = ' . (int) $book);

		if ($from) {
			$sub->where($db->quoteName('mcpbf.chapter_begin') . ' >= ' . (int) $from);
		}

		if ($to) {
			$sub->where($db->quoteName('mcpbf.chapter_end') . ' <= ' . (int) $to);
		}

		return 'EXISTS (' . $sub . ')';
	}

	protected function msgName(string $table, string $column, int $id): ?string
	{
		if ($id <= 0) {
			return null;
		}

		$value = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName($column))
				->from($this->db->quoteName($table))
				->where($this->db->quoteName('id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->loadResult();

		return $value !== null ? (string) $value : null;
	}

	/** Add keys to a JSON tool result (used by thin classes that wrap the base run()). */
	protected function msgWithExtra(ToolResult $result, array $extra): ToolResult
	{
		if ($result->isError || $extra === []) {
			return $result;
		}

		$data = json_decode((string) ($result->content[0]['text'] ?? ''), true);

		return \is_array($data) ? ToolResult::json($data + $extra) : $result;
	}
}
