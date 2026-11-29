<?php
/**
 * @package     MCP for Akeeba Backup Core
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjakeebabackup\Tools\Profiles;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjakeebabackup\Tools\AkeebaAccessTrait;
use Joomla\CMS\User\User;

/**
 * Lists Akeeba Backup profiles (#__akeebabackup_profiles).
 *
 * Profiles are Akeeba's "named bundle of backup settings" — destination folder,
 * archive format, included/excluded directories, post-processing engine, etc.
 * Every backup is taken against a profile. Site comes with profile id=1
 * ("Default Backup Profile") pre-installed; users add more via the admin UI's
 * Profiles screen.
 *
 * Read-only — no Akeeba Engine bootstrap needed, just SELECT from the table.
 */
final class ListAkeebaProfilesTool extends AbstractTool
{
	use AkeebaAccessTrait;

	public function getName(): string { return 'list_akeeba_profiles'; }

	public function getDescription(): string
	{
		return 'List the Akeeba Backup profiles at this account\'s access levels. Returns id, description, '
			. 'quickicon flag (1 = surfaced as a Quick Icon), and access level. The '
			. '`configuration` and `filters` columns are deliberately omitted from the '
			. 'list response (they are large serialized blobs); use get_akeeba_profile '
			. 'when you need the full profile detail.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$table = $this->db->getPrefix() . 'akeebabackup_profiles';

		// Surface a clear error if Akeeba Backup isn't installed, rather than
		// the generic "table doesn't exist" SQL throw. The MCP add-on is meant
		// to install cleanly on any Joomla site — if the user installed the
		// add-on without Akeeba Backup, they should see a friendly message.
		$tables = $this->db->getTableList();
		if (!in_array($table, $tables, true)) {
			return ToolResult::error(
				'Akeeba Backup is not installed on this site (its profiles table is missing). '
				. 'Install com_akeebabackup from https://www.akeeba.com/download/akeeba-backup.html, '
				. 'then this tool will work.'
			);
		}

		if ($refusal = $this->akeebaRefusal($actor)) {
			return $refusal;
		}

		$q = $this->db->getQuery(true)
			->select([
				$this->db->quoteName('id'),
				$this->db->quoteName('description'),
				$this->db->quoteName('quickicon'),
				$this->db->quoteName('access'),
			])
			->from($this->db->quoteName('#__akeebabackup_profiles'))
			->order($this->db->quoteName('id') . ' ASC');

		$rows = $this->db->setQuery($q)->loadAssocList() ?: [];

		// Akeeba's own profile selector lists only profiles at the account's access levels.
		$rows = array_values(array_filter($rows, fn (array $r): bool => $this->akeebaCanUseProfile($actor, (int) $r['access'])));

		// Cast for readability + downstream JSON shape stability.
		$out = array_map(static function (array $r): array {
			return [
				'id'          => (int) $r['id'],
				'description' => (string) $r['description'],
				'quickicon'   => (int) $r['quickicon'] === 1,
				'access'      => (int) $r['access'],
			];
		}, $rows);

		return ToolResult::json([
			'count'    => count($out),
			'profiles' => $out,
		]);
	}
}
