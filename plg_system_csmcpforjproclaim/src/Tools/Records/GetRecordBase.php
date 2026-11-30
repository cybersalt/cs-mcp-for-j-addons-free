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

/** One Proclaim record in full: the REST view's item fields plus related data. */
abstract class GetRecordBase extends AbstractTool
{
	use ProclaimBootTrait;
	use RecordToolTrait;

	public function getDescription(): string
	{
		$t = $this->t();

		return 'Get one Proclaim ' . $t['label'] . ' by id, in full' . $this->extraDescription()
			. '. Refuses records outside your account\'s campus/access levels.';
	}

	protected function extraDescription(): string
	{
		return '';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['id' => ['type' => 'integer', 'description' => ucfirst($this->t()['label']) . ' id.']],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	/** Opens with Access Web Services alone only where Proclaim's REST API offers the same (ProclaimTypes 'rest'). */
	protected function pcHasRestEquivalent(): bool
	{
		return $this->t()['rest'] !== '';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);
		$this->requireTypeAccess($actor, false);

		$row = $this->loadForRead($this->requirePositiveInt($arguments, 'id'), $actor);

		return ToolResult::json([$this->type() => $this->shapeItem($row, $actor, true)]);
	}
}
