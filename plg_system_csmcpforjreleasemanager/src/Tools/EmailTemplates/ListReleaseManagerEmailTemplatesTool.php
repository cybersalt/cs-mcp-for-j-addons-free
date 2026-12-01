<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\EmailTemplates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

/**
 * Release Manager's Email Templates screen. Release Manager ships a fixed set
 * of templates (one per notice it sends); the admin can edit them but not add
 * or delete them, so neither can the tools.
 */
final class ListReleaseManagerEmailTemplatesTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'list_release_manager_email_templates'; }

	public function getDescription(): string
	{
		return 'List the email templates Release Manager sends from (one per notice, such as the new-install notice to the store '
			. 'owner or the rate-limit notice): id, template_key, subject, state (1 = sent, 0 = switched off) and last change. '
			. 'Read the body with get_release_manager_email_template.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'search' => ['type' => 'string', 'description' => 'Part of the template key or subject.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($refusal = $this->requireReleaseManager($actor)) {
			return $refusal;
		}

		$q = $this->db->getQuery(true)
			->select($this->db->quoteName(['id', 'template_key', 'subject', 'state', 'created', 'modified']))
			->from($this->db->quoteName('#__csrm_email_templates'))
			->order($this->db->quoteName('template_key') . ' ASC');

		$search = trim((string) ($arguments['search'] ?? ''));

		if ($search !== '') {
			$like = $this->db->quote('%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%');
			$q->where('(' . $this->db->quoteName('template_key') . ' LIKE ' . $like . ' OR ' . $this->db->quoteName('subject') . ' LIKE ' . $like . ')');
		}

		$rows = $this->db->setQuery($q)->loadAssocList() ?: [];

		foreach ($rows as &$row) {
			$row['id']    = (int) $row['id'];
			$row['state'] = (int) $row['state'];
		}
		unset($row);

		return ToolResult::json(['count' => \count($rows), 'templates' => $rows]);
	}
}
