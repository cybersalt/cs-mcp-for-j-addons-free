<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Topics;

\defined('_JEXEC') or die;

use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\Database\ParameterType;

/**
 * The topic edit form (admin/forms/topic.xml), as tool arguments, and the save
 * through CS Continuous Learning's own TopicModel.
 *
 * ---------------------------------------------------------------------------
 * TWO TRAPS IN TopicModel::save() FOR A PARTIAL SAVE
 * ---------------------------------------------------------------------------
 *
 * The admin form always posts every field, so TopicModel can assume it gets
 * them all. A tool that sends only what changed must not let it assume that:
 *
 *   - No parent_id in the data → it sets parent 0 / level 1 (moves the topic
 *     to the top). No alias → it regenerates one from the title. So every save
 *     carries the current parent_id, title and alias unless they change.
 *   - quiz_questions present but not an array → stored as [] (picks wiped).
 *     Picks are only written by set_cslearning_topic_quiz, as an array.
 *
 * The description is filtered like the form's `filter="safehtml"`, and a new
 * topic's alias is made unique like Quick Create Topic does, because the
 * router finds a topic by its alias.
 */
trait TopicSupportTrait
{
	private const CSL_STATES = ['published' => 1, 'unpublished' => 0, 'archived' => 2, 'trashed' => -2];

	private const CSL_ROBOTS = ['', 'index, follow', 'noindex, follow', 'index, nofollow', 'noindex, nofollow'];

	private const CSL_ORDERS = ['random', 'sequential', 'round_robin'];

	/** The form fields a tool may set, with their JSON schema. */
	protected function cslTopicProperties(): array
	{
		return [
			'title'              => ['type' => 'string', 'description' => 'Topic title.'],
			'alias'              => ['type' => 'string', 'description' => 'URL alias (topic pages are /<menu alias>/<topic alias>). Made URL-safe; must be unique.'],
			'description'        => ['type' => 'string', 'description' => 'Description (HTML, filtered like the editor\'s safe HTML). Shown on the topic page and the topics list.'],
			'state'              => ['type' => 'string', 'enum' => array_keys(self::CSL_STATES), 'description' => 'Status.'],
			'parent_id'          => ['type' => 'integer', 'description' => 'Parent topic id; 0 for a top-level topic.'],
			'image'              => ['type' => 'string', 'description' => 'Image path, e.g. images/learn/topic.jpg ("" for none).'],
			'image_alt'          => ['type' => 'string', 'description' => 'Image alt text.'],
			'language'           => ['type' => 'string', 'description' => 'Content language tag, or "*" for all.'],
			'note'               => ['type' => 'string', 'description' => 'Admin note.'],
			'metadesc'           => ['type' => 'string', 'description' => 'Meta description.'],
			'metakey'            => ['type' => 'string', 'description' => 'Meta keywords.'],
			'robots'             => ['type' => 'string', 'enum' => ['use_global', 'index, follow', 'noindex, follow', 'index, nofollow', 'noindex, nofollow'], 'description' => 'Robots meta tag; use_global for Global.'],
			'author'             => ['type' => 'string', 'description' => 'Author meta tag.'],
			'rights'             => ['type' => 'string', 'description' => 'Content rights meta tag.'],
			'show_description'   => ['type' => 'string', 'enum' => ['use_global', 'show', 'hide'], 'description' => 'Options tab: show the description on the topic page.'],
			'show_quiz'          => ['type' => 'boolean', 'description' => 'Quiz tab: show a topic quiz on the topic page.'],
			'quiz_passing_score' => ['type' => 'integer', 'description' => 'Quiz tab: pass mark in percent, 0-100; -1 to use the Options default.'],
			'quiz_num_questions' => ['type' => 'integer', 'description' => 'Quiz tab: how many questions to ask; 0 = all.'],
			'quiz_order'         => ['type' => 'string', 'enum' => self::CSL_ORDERS, 'description' => 'Quiz tab: random, sequential (article by article) or round_robin (one from each article in turn).'],
		];
	}

	/**
	 * Tool arguments → TopicModel data (only the keys given), checked.
	 *
	 * @param array<string,mixed> $current the stored row when updating, [] when creating
	 * @return array<string,mixed>
	 */
	protected function cslTopicData(array $arguments, array $current): array
	{
		$data   = [];
		$string = static function (string $key, int $max = 400) use ($arguments): string {
			$value = $arguments[$key];

			if (!\is_scalar($value) || \is_bool($value)) {
				throw new \InvalidArgumentException($key . ' must be text.');
			}

			$value = trim((string) $value);

			if (mb_strlen($value) > $max) {
				throw new \InvalidArgumentException($key . ' is longer than ' . $max . ' characters.');
			}

			return $value;
		};

		if (\array_key_exists('title', $arguments)) {
			$data['title'] = trim((string) InputFilter::getInstance()->clean($string('title', 255), 'string'));

			if ($data['title'] === '') {
				throw new \InvalidArgumentException('title cannot be empty.');
			}
		}

		if (\array_key_exists('alias', $arguments)) {
			$data['alias'] = OutputFilter::stringURLSafe($string('alias'));

			if ($data['alias'] === '') {
				throw new \InvalidArgumentException('alias has nothing URL-safe in it; use letters, digits and hyphens.');
			}
		}

		if (\array_key_exists('description', $arguments)) {
			$data['description'] = trim((string) InputFilter::getInstance([], [], 1, 1)->clean($string('description', 100000), 'html'));
		}

		if (\array_key_exists('state', $arguments)) {
			if (!\array_key_exists((string) $arguments['state'], self::CSL_STATES)) {
				throw new \InvalidArgumentException('state must be one of ' . implode(', ', array_keys(self::CSL_STATES)) . '.');
			}

			$data['state'] = self::CSL_STATES[(string) $arguments['state']];
		}

		if (\array_key_exists('parent_id', $arguments)) {
			$parent = (int) $arguments['parent_id'];

			if ($parent < 0) {
				throw new \InvalidArgumentException('parent_id must be 0 or a topic id.');
			}

			if ($parent > 0) {
				$this->cslTopic($parent);

				if ($current !== [] && $this->cslIsSelfOrDescendant($parent, (int) $current['id'])) {
					throw new \InvalidArgumentException('parent_id ' . $parent . ' is this topic or one of its sub-topics; a topic cannot sit under itself.');
				}
			}

			$data['parent_id'] = $parent;
		}

		if (\array_key_exists('image', $arguments)) {
			$image = $string('image', 255);

			if ($image !== '' && (preg_match('#^[a-z][a-z0-9+.-]*:#i', explode('#', $image)[0]) && !preg_match('#^https?://#i', $image))) {
				throw new \InvalidArgumentException('image must be a site path such as images/learn/topic.jpg or an http(s) URL.');
			}

			$data['image'] = $image;
		}

		foreach (['image_alt' => 255, 'note' => 255, 'metadesc' => 2000, 'metakey' => 2000] as $key => $max) {
			if (\array_key_exists($key, $arguments)) {
				$data[$key] = trim((string) InputFilter::getInstance()->clean($string($key, $max), 'string'));
			}
		}

		if (\array_key_exists('language', $arguments)) {
			$language = $string('language', 7);

			if ($language !== '*' && !$this->cslLanguageExists($language)) {
				throw new \InvalidArgumentException('language "' . $language . '" is not a content language on this site; use "*" for all.');
			}

			$data['language'] = $language;
		}

		// The metadata and params JSON: patched, never replaced.
		$metadata = [];

		if (\array_key_exists('robots', $arguments)) {
			$robots = (string) $arguments['robots'] === 'use_global' ? '' : (string) $arguments['robots'];

			if (!\in_array($robots, self::CSL_ROBOTS, true)) {
				throw new \InvalidArgumentException('robots must be use_global, "index, follow", "noindex, follow", "index, nofollow" or "noindex, nofollow".');
			}

			$metadata['robots'] = $robots;
		}

		foreach (['author' => 255, 'rights' => 1000] as $key => $max) {
			if (\array_key_exists($key, $arguments)) {
				$metadata[$key] = trim((string) InputFilter::getInstance()->clean($string($key, $max), 'string'));
			}
		}

		if ($metadata !== []) {
			$data['metadata'] = array_merge(json_decode((string) ($current['metadata'] ?? ''), true) ?: [], $metadata);
		}

		if (\array_key_exists('show_description', $arguments)) {
			$map = ['use_global' => '', 'show' => '1', 'hide' => '0'];

			if (!isset($map[(string) $arguments['show_description']])) {
				throw new \InvalidArgumentException('show_description must be use_global, show or hide.');
			}

			$data['params'] = array_merge(json_decode((string) ($current['params'] ?? ''), true) ?: [], ['show_description' => $map[(string) $arguments['show_description']]]);
		}

		// Quiz tab.
		if (\array_key_exists('show_quiz', $arguments)) {
			$data['show_quiz'] = $this->cslBool($arguments, 'show_quiz', false) ? 1 : 0;
		}

		if (\array_key_exists('quiz_passing_score', $arguments)) {
			$score = $arguments['quiz_passing_score'];

			if ($score === null || $score === '' || (int) $score === -1) {
				$data['quiz_passing_score'] = '';
			} elseif (!is_numeric($score) || (int) $score < 0 || (int) $score > 100) {
				throw new \InvalidArgumentException('quiz_passing_score must be 0-100, or -1 for the Options default.');
			} else {
				$data['quiz_passing_score'] = (string) (int) $score;
			}
		}

		if (\array_key_exists('quiz_num_questions', $arguments)) {
			if (!is_numeric($arguments['quiz_num_questions']) || (int) $arguments['quiz_num_questions'] < 0) {
				throw new \InvalidArgumentException('quiz_num_questions must be 0 (all) or more.');
			}

			$data['quiz_num_questions'] = (int) $arguments['quiz_num_questions'];
		}

		if (\array_key_exists('quiz_order', $arguments)) {
			if (!\in_array((string) $arguments['quiz_order'], self::CSL_ORDERS, true)) {
				throw new \InvalidArgumentException('quiz_order must be ' . implode(', ', self::CSL_ORDERS) . '.');
			}

			$data['quiz_order'] = (string) $arguments['quiz_order'];
		}

		return $data;
	}

	/** An alias no other topic uses ("-2", "-3" added as Quick Create Topic does). */
	protected function cslUniqueAlias(string $alias, int $exceptId = 0): string
	{
		$base = $alias;
		$i    = 2;

		while ($this->cslAliasTaken($alias, $exceptId)) {
			$alias = $base . '-' . $i++;
		}

		return $alias;
	}

	protected function cslAliasTaken(string $alias, int $exceptId = 0): bool
	{
		$db = $this->db;

		return (int) $db->setQuery(
			$db->createQuery()
				->select('COUNT(*)')
				->from($db->quoteName(self::CSL_TOPICS))
				->where($db->quoteName('alias') . ' = :alias')
				->where($db->quoteName('id') . ' <> :id')
				->bind(':alias', $alias)
				->bind(':id', $exceptId, ParameterType::INTEGER)
		)->loadResult() > 0;
	}

	/** Is $candidate the topic $topicId or below it? */
	protected function cslIsSelfOrDescendant(int $candidate, int $topicId): bool
	{
		$db   = $this->db;
		$seen = [];

		while ($candidate > 0 && !isset($seen[$candidate])) {
			if ($candidate === $topicId) {
				return true;
			}

			$seen[$candidate] = true;
			$candidate        = (int) $db->setQuery(
				$db->createQuery()->select($db->quoteName('parent_id'))->from($db->quoteName(self::CSL_TOPICS))
					->where($db->quoteName('id') . ' = :id')->bind(':id', $candidate, ParameterType::INTEGER)
			)->loadResult();
		}

		return false;
	}

	protected function cslLanguageExists(string $tag): bool
	{
		$db = $this->db;

		return (int) $db->setQuery(
			$db->createQuery()->select('COUNT(*)')->from($db->quoteName('#__languages'))
				->where($db->quoteName('lang_code') . ' = :tag')->bind(':tag', $tag)
		)->loadResult() > 0;
	}

	/**
	 * Save through CS Continuous Learning's TopicModel and return the stored row.
	 *
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	protected function cslSaveTopic(array $data): array
	{
		/** @var \CSLearning\Component\CSLearning\Administrator\Model\TopicModel $model */
		$model  = $this->getModel(self::CSL_COMPONENT, 'Topic');
		$result = $this->saveAdminModel($model, $data);

		if ($result['id'] <= 0) {
			throw new \RuntimeException('CS Continuous Learning\'s Topic model refused the topic' . ($result['error'] !== '' ? ': ' . $this->cslModelError($result['error']) : '.') . ' Nothing was saved.');
		}

		$this->cslCleanCache();

		$row = $this->cslTopic($result['id']);

		if (!$result['ok'] && $result['error'] !== '') {
			$row['_warning'] = 'Saved, but a plugin reported: ' . $this->cslModelError($result['error']);
		}

		return $row;
	}

	/**
	 * A topic for output.
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	protected function cslTopicView(array $row): array
	{
		$params   = json_decode((string) ($row['params'] ?? ''), true) ?: [];
		$metadata = json_decode((string) ($row['metadata'] ?? ''), true) ?: [];
		$show     = (string) ($params['show_description'] ?? '');
		$state    = array_search((int) $row['state'], self::CSL_STATES, true);

		return [
			'id'                 => (int) $row['id'],
			'title'              => (string) $row['title'],
			'alias'              => (string) $row['alias'],
			'state'              => $state === false ? (int) $row['state'] : $state,
			'parent_id'          => (int) $row['parent_id'],
			'level'              => (int) $row['level'],
			'ordering_lft'       => (int) $row['lft'],
			'description'        => (string) ($row['description'] ?? ''),
			'image'              => (string) ($row['image'] ?? ''),
			'image_alt'          => (string) ($row['image_alt'] ?? ''),
			'language'           => (string) ($row['language'] ?? ''),
			'note'               => (string) ($row['note'] ?? ''),
			'metadesc'           => (string) ($row['metadesc'] ?? ''),
			'metakey'            => (string) ($row['metakey'] ?? ''),
			'robots'             => ($metadata['robots'] ?? '') === '' ? 'use_global' : (string) $metadata['robots'],
			'author'             => (string) ($metadata['author'] ?? ''),
			'rights'             => (string) ($metadata['rights'] ?? ''),
			'show_description'   => $show === '' ? 'use_global' : ($show === '1' ? 'show' : 'hide'),
			'quiz'               => [
				'show_quiz'          => (int) ($row['show_quiz'] ?? 0) === 1,
				'quiz_passing_score' => (string) ($row['quiz_passing_score'] ?? '') === '' ? 'options default' : (int) $row['quiz_passing_score'],
				'quiz_num_questions' => (int) ($row['quiz_num_questions'] ?? 0),
				'quiz_order'         => (string) ($row['quiz_order'] ?? 'random'),
				'questions_to_use'   => (int) ($row['quiz_pick'] ?? 0) === 1 ? ($this->cslHasPro() ? 'picked' : 'picked, but CS Continuous Learning Pro is off, so all') : 'all',
				'picked_count'       => \count($this->cslPicks($row['quiz_questions'] ?? null)),
			],
			'created_time'       => (string) ($row['created_time'] ?? ''),
			'created_user_id'    => (int) ($row['created_user_id'] ?? 0),
			'modified_time'      => (string) ($row['modified_time'] ?? ''),
			'modified_user_id'   => (int) ($row['modified_user_id'] ?? 0),
			'hits'               => (int) ($row['hits'] ?? 0),
			'site_link'          => $this->cslTopicLink((int) $row['id']),
		];
	}
}
