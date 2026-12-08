<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Discuss;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/**
 * Write the #__kunenadiscuss row the way Kunena Discuss's own
 * createReference() / updateReference() / deleteReference() do. Linking needs
 * a visible topic; unlinking is what allows a topic to be trashed afterwards.
 */
final class SetDiscussLinkTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_discuss_link'; }

	public function getDescription(): string
	{
		return 'Link an article to an existing Kunena topic as its Kunena Discuss thread (or point it at another topic), or unlink '
			. 'it. Writes the same #__kunenadiscuss row the plugin writes. After unlinking, the plugin shows no thread for the '
			. 'article (or, if it creates topics on first visit, a new one), and the old topic may then be trashed safely.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'article_id' => ['type' => 'integer'],
				'action'     => ['type' => 'string', 'enum' => ['link', 'unlink']],
				'topic_id'   => ['type' => 'integer', 'description' => 'link: the topic.'],
			],
			'required'             => ['article_id', 'action'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.edit');

		if (!$this->kuTableExists('kunenadiscuss')) {
			if (($arguments['action'] ?? '') !== 'link') {
				return ToolResult::json(['ok' => false, 'error' => 'No #__kunenadiscuss table: Kunena Discuss has never run on this site, so nothing is linked.'], true);
			}

			// The table Kunena Discuss creates on its first run (KunenaDiscussHelper::createTable()), same definition.
			$this->db->setQuery(
				'CREATE TABLE IF NOT EXISTS ' . $this->db->quoteName('#__kunenadiscuss')
				. " (`content_id` int(11) NOT NULL default '0', `thread_id` int(11) NOT NULL default '0', PRIMARY KEY (`content_id`))"
			)->execute();
			self::$kuTableListCache = null;
		}

		$db        = $this->db;
		$articleId = $this->requirePositiveInt($arguments, 'article_id');
		$action    = (string) ($arguments['action'] ?? '');
		$before    = (int) $db->setQuery('SELECT thread_id FROM ' . $db->quoteName('#__kunenadiscuss') . ' WHERE content_id = ' . $articleId)->loadResult();

		if (!$db->setQuery('SELECT id FROM ' . $db->quoteName('#__content') . ' WHERE id = ' . $articleId)->loadResult()) {
			throw new \InvalidArgumentException('No article with id ' . $articleId . '.');
		}

		if ($action === 'unlink') {
			$db->setQuery('DELETE FROM ' . $db->quoteName('#__kunenadiscuss') . ' WHERE content_id = ' . $articleId)->execute();
		} elseif ($action === 'link') {
			$topicId = $this->requirePositiveInt($arguments, 'topic_id');
			$topic   = $db->setQuery('SELECT id, hold, moved_id FROM ' . $db->quoteName('#__kunena_topics') . ' WHERE id = ' . $topicId)->loadAssoc();

			if (!$topic) {
				throw new \InvalidArgumentException('No Kunena topic with id ' . $topicId . '.');
			}

			if ((int) $topic['hold'] !== 0 && !(int) $topic['moved_id']) {
				throw new \InvalidArgumentException('Topic ' . $topicId . ' is ' . $this->kuHoldLabel((int) $topic['hold']) . '; linking an article to a hidden topic makes the article page fail. Nothing was changed.');
			}

			$before
				? $db->setQuery('UPDATE ' . $db->quoteName('#__kunenadiscuss') . ' SET thread_id = ' . $topicId . ' WHERE content_id = ' . $articleId)->execute()
				: $db->setQuery('INSERT INTO ' . $db->quoteName('#__kunenadiscuss') . ' (content_id, thread_id) VALUES (' . $articleId . ', ' . $topicId . ')')->execute();
		} else {
			throw new \InvalidArgumentException('action must be link or unlink.');
		}

		$after = (int) $db->setQuery('SELECT thread_id FROM ' . $db->quoteName('#__kunenadiscuss') . ' WHERE content_id = ' . $articleId)->loadResult();
		$ok    = $action === 'unlink' ? $after === 0 : $after === (int) $arguments['topic_id'];

		return ToolResult::json(['ok' => $ok, 'article_id' => $articleId, 'topic_before' => $before ?: null, 'topic_now' => $after ?: null], !$ok);
	}
}
