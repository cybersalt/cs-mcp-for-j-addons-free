<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;

/** Creates a record through Proclaim's admin model, with its REST API's write rules. */
abstract class CreateRecordBase extends AbstractTool
{
	use ProclaimBootTrait;
	use RecordToolTrait;
	use RecordWriteTrait;

	public function getDescription(): string
	{
		$t = $this->t();

		return 'Create a Proclaim ' . $t['label'] . '. Pass the fields as Proclaim\'s ' . $t['label'] . ' form names them '
			. '(list_proclaim_fields type "' . $this->type() . '"). Proclaim\'s form validates and filters them. '
			. 'Needs Create on Proclaim\'s ' . $t['label'] . ' permissions; without Edit State it is saved unpublished and '
			. 'marked for review, as Proclaim\'s REST API does. Logged in Joomla\'s action log.' . $this->extraDescription();
	}

	protected function extraDescription(): string
	{
		return '';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['fields' => $this->fieldsSchema()],
			'required'             => ['fields'],
			'additionalProperties' => false,
		];
	}

	/** Opens with Access Web Services alone only where Proclaim's REST API offers the same (ProclaimTypes 'rest'). */
	protected function pcHasRestEquivalent(): bool
	{
		return $this->t()['rest'] === 'rw';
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

		$t = $this->t();
		$this->pcRequireCreate($actor, $t['section'], $t['label']);

		if (!\is_array($arguments['fields'] ?? null) || $arguments['fields'] === []) {
			throw new \InvalidArgumentException('fields is required: an object of field => value.');
		}

		[$id, $messages] = $this->saveRecord($arguments['fields'], null, $actor);

		$row = $this->pcRow($t['table'], $id);

		$out = ['ok' => true, 'created' => true, 'id' => $id, $this->type() => $row !== null ? $this->shapeItem($row, $actor, true) : null];

		if ($messages !== []) {
			$out['messages'] = $messages;
		}

		return ToolResult::json($out);
	}
}
