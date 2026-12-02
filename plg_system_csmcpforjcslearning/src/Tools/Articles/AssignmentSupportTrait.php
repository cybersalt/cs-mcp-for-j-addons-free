<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Articles;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Article ↔ topic rows in the Topics field, written the way the Articles
 * screen's batch writes them (ArticlesController::batch): one #__fields_values
 * row per topic, value = the topic id. Only articles the actor may edit in
 * com_content are touched; the others are reported, as the batch warns.
 */
trait AssignmentSupportTrait
{
	/**
	 * Split ids into articles the actor may edit and the rest.
	 *
	 * @param int[] $ids
	 * @return array{allowed:array<int,array<string,mixed>>,refused:array<int,array<string,mixed>>,missing:int[]}
	 */
	protected function cslSplitEditable(User $actor, array $ids): array
	{
		$articles = $this->cslArticles($ids);
		$allowed  = [];
		$refused  = [];

		foreach ($articles as $id => $article) {
			if ($this->cslCanEditArticle($actor, $id, $article['created_by'])) {
				$allowed[$id] = $article;
			} else {
				$refused[] = ['id' => $id, 'title' => $article['title'], 'reason' => 'you may not edit this article in Joomla\'s Articles'];
			}
		}

		return ['allowed' => $allowed, 'refused' => $refused, 'missing' => array_values(array_diff($ids, array_keys($articles)))];
	}

	/** Add one assignment unless it is there; true when added. */
	protected function cslAssign(int $fieldId, int $articleId, int $topicId): bool
	{
		$db    = $this->db;
		$item  = (string) $articleId;
		$value = (string) $topicId;

		$exists = (int) $db->setQuery(
			$db->createQuery()
				->select('COUNT(*)')
				->from($db->quoteName('#__fields_values'))
				->where($db->quoteName('field_id') . ' = :fid')
				->where($db->quoteName('item_id') . ' = :item')
				->where($db->quoteName('value') . ' = :value')
				->bind(':fid', $fieldId, ParameterType::INTEGER)
				->bind(':item', $item)
				->bind(':value', $value)
		)->loadResult();

		if ($exists) {
			return false;
		}

		$row = (object) ['field_id' => $fieldId, 'item_id' => $item, 'value' => $value];
		$db->insertObject('#__fields_values', $row);

		return true;
	}

	/** Remove one assignment; the number of rows removed. */
	protected function cslUnassign(int $fieldId, int $articleId, int $topicId): int
	{
		$db    = $this->db;
		$item  = (string) $articleId;
		$value = (string) $topicId;

		$db->setQuery(
			$db->createQuery()
				->delete($db->quoteName('#__fields_values'))
				->where($db->quoteName('field_id') . ' = :fid')
				->where($db->quoteName('item_id') . ' = :item')
				->where($db->quoteName('value') . ' = :value')
				->bind(':fid', $fieldId, ParameterType::INTEGER)
				->bind(':item', $item)
				->bind(':value', $value)
		)->execute();

		return (int) $db->getAffectedRows();
	}

	/** A warning when the topic is not published: the editor's Topics picker lists only published topics. */
	protected function cslUnpublishedWarning(array $topic): ?string
	{
		if ((int) $topic['state'] === 1) {
			return null;
		}

		return 'Topic ' . $topic['id'] . ' ("' . $topic['title'] . '") is not published. The article editor\'s Topics field only lists '
			. 'published topics, so saving one of these articles in the editor drops this assignment.';
	}
}
