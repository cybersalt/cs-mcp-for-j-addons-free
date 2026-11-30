<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The Templates list's Copy button (CwmtemplateController::copy() →
 * CwmtemplateModel::copy()): a copy titled "<title> - copy", owned by the
 * caller and, for a campus user, assigned to their first campus. That
 * controller checks nothing beyond admin access; copying creates a template,
 * so this asks Create on Proclaim's templates (what allowAdd() would ask),
 * plus core.admin like every template write here (TemplateAccessTrait).
 */
final class CopyTemplateTool extends AbstractTool
{
	use ProclaimBootTrait;
	use TemplateAccessTrait;

	public function getName(): string { return 'copy_proclaim_template'; }

	public function getDescription(): string
	{
		return 'Copy one or more Proclaim templates, as the Templates list\'s Copy button does: each copy is titled "<title> - copy", '
			. 'keeps every display setting, and is yours (a campus user\'s copy goes to their first campus). A campus user copies a '
			. 'shared template before changing it. Needs Configure ACL & Options (core.admin) and Create on Proclaim\'s template permissions. Returns the new ids; change '
			. 'them with update_proclaim_template. Logged in Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 20]],
			'required'             => ['ids'],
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
		$this->pcRequireRead($actor);
		$this->requireTypeAccess($actor, true);
		$this->pcRequireCreate($actor, 'template', 'template');

		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['ids'] ?? [])), static fn (int $i): bool => $i > 0)));

		if ($ids === [] || \count($ids) > 20) {
			throw new \InvalidArgumentException('ids must list 1 to 20 template ids.');
		}

		$done    = [];
		$refused = [];

		foreach ($ids as $id) {
			try {
				$row = $this->pcRow('#__bsms_templates', $id);

				if ($row === null) {
					throw new \InvalidArgumentException('no template with this id');
				}

				$this->pcRequireCampusAccess($actor, $row, 'Template ' . $id);

				$before = $this->maxId();
				$cid    = [$id];
				$this->pcModel('Cwmtemplate')->copy($cid);
				$newId  = $this->newCopyId($before, (string) $row['title'] . ' - copy', (int) $actor->id);

				if ($newId === 0) {
					throw new \RuntimeException('Proclaim reported success but no copy was found.');
				}

				$this->pcLog('ADDED', (string) $row['title'] . ' - copy', 'template', $newId);
				$done[] = ['source_id' => $id, 'id' => $newId, 'title' => (string) $row['title'] . ' - copy'];
			} catch (\Throwable $e) {
				$refused[] = ['id' => $id, 'reason' => $this->exceptionTextForClient($e, $actor)];
			}
		}

		return ToolResult::json(['ok' => $refused === [], 'copied' => $done, 'refused' => $refused], $done === [] && $refused !== []);
	}

	private function maxId(): int
	{
		$db = $this->db;

		return (int) $db->setQuery($db->getQuery(true)->select('MAX(' . $db->quoteName('id') . ')')->from($db->quoteName('#__bsms_templates')))->loadResult();
	}

	private function newCopyId(int $after, string $title, int $userId): int
	{
		$db = $this->db;

		return (int) $db->setQuery(
			$db->getQuery(true)
				->select('MAX(' . $db->quoteName('id') . ')')
				->from($db->quoteName('#__bsms_templates'))
				->where($db->quoteName('id') . ' > :after')
				->where($db->quoteName('title') . ' = :title')
				->where($db->quoteName('created_by') . ' = :uid')
				->bind(':after', $after, ParameterType::INTEGER)
				->bind(':title', $title)
				->bind(':uid', $userId, ParameterType::INTEGER)
		)->loadResult();
	}
}
