<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Smilies;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

/** Kunena's smiley form (SmiliesController::save()), which writes #__kunena_smileys directly; so does this. */
final class SetSmileyTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_smiley'; }

	public function getDescription(): string
	{
		return 'Add a Kunena smiley (no id) or change one: the code typed in posts (max 12 characters, unique), the image file name '
			. 'in Kunena\'s emoticon folder, and whether it shows on the editor\'s emoticon bar.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'           => ['type' => 'integer', 'description' => 'Leave out to add.'],
				'code'         => ['type' => 'string'],
				'image'        => ['type' => 'string', 'description' => 'Image file name.'],
				'emoticon_bar' => ['type' => 'boolean'],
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
		$row = $id ? $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_smileys') . ' WHERE id = ' . $id)->loadAssoc() : null;

		if ($id && !$row) {
			throw new \InvalidArgumentException('No Kunena smiley with id ' . $id . '.');
		}

		$code  = isset($arguments['code']) ? trim((string) $arguments['code']) : (string) ($row['code'] ?? '');
		$image = isset($arguments['image']) ? basename((string) $arguments['image']) : (string) ($row['location'] ?? '');
		$bar   = isset($arguments['emoticon_bar']) ? (int) (bool) $arguments['emoticon_bar'] : (int) ($row['emoticonbar'] ?? 0);

		if ($code === '' || mb_strlen($code) > 12) {
			throw new \InvalidArgumentException('code is required and holds at most 12 characters.');
		}

		if ((int) $db->setQuery('SELECT id FROM ' . $db->quoteName('#__kunena_smileys') . ' WHERE code = ' . $db->quote($code) . ' AND id <> ' . $id)->loadResult()) {
			throw new \InvalidArgumentException('Another smiley already uses the code "' . $code . '".');
		}

		if ($id) {
			$db->setQuery('UPDATE ' . $db->quoteName('#__kunena_smileys') . ' SET code = ' . $db->quote($code) . ', location = ' . $db->quote($image) . ', emoticonbar = ' . $bar . ' WHERE id = ' . $id)->execute();
		} else {
			$db->setQuery('INSERT INTO ' . $db->quoteName('#__kunena_smileys') . ' (code, location, emoticonbar) VALUES (' . $db->quote($code) . ', ' . $db->quote($image) . ', ' . $bar . ')')->execute();
			$id = (int) $db->insertid();
		}

		$saved = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__kunena_smileys') . ' WHERE id = ' . $id)->loadAssoc();

		return ToolResult::json(['ok' => (bool) $saved, 'smiley' => $saved], !$saved);
	}
}
