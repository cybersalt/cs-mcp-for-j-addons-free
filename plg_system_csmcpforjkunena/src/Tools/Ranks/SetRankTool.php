<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Ranks;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/** Kunena's rank form (RankController::save()), which writes #__kunena_ranks directly; so does this. */
final class SetRankTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_rank'; }

	public function getDescription(): string
	{
		return 'Create a Kunena user rank (no id) or change one: title, minimum posts, special (given by hand with '
			. 'update_kunena_user, not earned by posts) and image file name from media/kunena/ranks (list_kunena_ranks lists them).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'        => ['type' => 'integer', 'description' => 'Leave out to create.'],
				'title'     => ['type' => 'string'],
				'min_posts' => ['type' => 'integer'],
				'special'   => ['type' => 'boolean'],
				'image'     => ['type' => 'string', 'description' => 'File name in media/kunena/ranks.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor, 'core.admin');

		$db  = $this->db;
		$id  = (int) ($arguments['id'] ?? 0);
		$row = $id ? $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_ranks') . ' WHERE rankId = ' . $id)->loadAssoc() : null;

		if ($id && !$row) {
			throw new \InvalidArgumentException('No Kunena rank with id ' . $id . '.');
		}

		$title   = isset($arguments['title']) ? trim((string) $arguments['title']) : (string) ($row['rankTitle'] ?? '');
		$min     = isset($arguments['min_posts']) ? max(0, (int) $arguments['min_posts']) : (int) ($row['rankMin'] ?? 0);
		$special = isset($arguments['special']) ? (int) (bool) $arguments['special'] : (int) ($row['rankSpecial'] ?? 0);
		$image   = isset($arguments['image']) ? basename((string) $arguments['image']) : (string) ($row['rankImage'] ?? '');

		if ($title === '' || mb_strlen($title) > 250) {
			throw new \InvalidArgumentException('title is required (max 250 characters).');
		}

		$warning = $image !== '' && !is_file(JPATH_ROOT . '/media/kunena/ranks/' . $image) ? 'media/kunena/ranks/' . $image . ' does not exist; the rank will show a broken image.' : null;

		if ($id) {
			$db->setQuery(
				'UPDATE ' . $db->quoteName('#__kunena_ranks') . ' SET rankTitle = ' . $db->quote($title) . ', rankImage = ' . $db->quote($image)
				. ', rankSpecial = ' . $special . ', rankMin = ' . $min . ' WHERE rankId = ' . $id
			)->execute();
		} else {
			$db->setQuery(
				'INSERT INTO ' . $db->quoteName('#__kunena_ranks') . ' (rankTitle, rankImage, rankSpecial, rankMin) VALUES ('
				. $db->quote($title) . ', ' . $db->quote($image) . ', ' . $special . ', ' . $min . ')'
			)->execute();
			$id = (int) $db->insertid();
		}

		$saved = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_ranks') . ' WHERE rankId = ' . $id)->loadAssoc();

		return ToolResult::json(['ok' => (bool) $saved, 'rank' => $saved, 'warning' => $warning], !$saved);
	}
}
