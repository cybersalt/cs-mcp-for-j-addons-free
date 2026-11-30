<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmscriptureHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmstudyteacherHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\User;

/**
 * The message screen's "Save as Copy": the form's values, with id 0, saved
 * while the request says task=save2copy and id=<original>, which is what makes
 * CwmmessageModel::save() give the copy its own title, alias
 * (Cwmalias::forCopy()) and episode number (CwmepisodenumberHelper::forCopy()).
 * The form carries the teachers, scriptures and topics, so they are copied;
 * media files are not (they are separate records). Saved through
 * create_proclaim_message, so Create, Edit State/review and logging apply.
 */
final class CopyMessageTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MessageSupportTrait;

	/** Columns a copy starts fresh on. */
	private const FRESH = ['id', 'asset_id', 'hits', 'created', 'created_by', 'created_by_alias', 'modified', 'modified_by', 'checked_out', 'checked_out_time', 'ordering', 'rules'];

	public function getName(): string { return 'copy_proclaim_message'; }

	public function getDescription(): string
	{
		return 'Copy a Proclaim message, like "Save as Copy" on the message screen: same fields, teachers, scriptures and topics; '
			. 'Proclaim gives the copy its own title ("... (2)"), alias and episode number unless you pass a title. Media '
			. 'files are not copied. state sets the copy\'s state (default: the original\'s; without Edit State it is saved '
			. 'unpublished for review). Needs Create on Proclaim\'s message permissions. Returns the new message.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'id'    => ['type' => 'integer', 'description' => 'The message to copy.'],
				'title' => ['type' => 'string', 'description' => 'Title for the copy (default: Proclaim\'s copy title).'],
				'state' => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived'], 'description' => 'State of the copy.'],
			],
			'required'             => ['id'],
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
		$this->pcRequireCreate($actor, 'message', 'message');

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->pcRow('#__bsms_studies', $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim message with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $row, 'Message ' . $id);

		$form = $this->pcModel('Cwmmessage')->getForm([], false);

		if (!$form instanceof Form) {
			throw new \RuntimeException('Proclaim\'s message form could not be loaded.');
		}

		$known  = array_column($this->pcFormFields($form), 0);
		$fields = [];

		foreach ($row as $col => $value) {
			if (\in_array($col, $known, true) && !\in_array($col, self::FRESH, true) && $value !== null) {
				$fields[$col] = $value;
			}
		}

		if (\is_string($fields['params'] ?? null)) {
			$fields['params'] = json_decode($fields['params'], true) ?: [];
		}

		unset($fields['params']['pending_review']);

		if (isset($arguments['title']) && trim((string) $arguments['title']) !== '') {
			$fields['studytitle'] = trim((string) $arguments['title']);
			unset($fields['alias']);
		}

		if (isset($arguments['state'])) {
			$fields['published'] = $this->pcParseState($arguments['state']);
		}

		if (!$actor->authorise('core.edit.state', 'com_proclaim.message')) {
			unset($fields['published']);
		}

		$fields['teachers']   = array_map(static fn (object $t): int => (int) $t->teacher_id, CwmstudyteacherHelper::getTeachersForStudy($id));
		$fields['scriptures'] = array_map(static fn (object $r): array => ['reference_text' => $r->referenceText, 'bible_version' => $r->bibleVersion], CwmscriptureHelper::getScripturesForStudy($id));
		$fields['topics']     = array_column($this->msgTopics($id), 'id');

		// CwmmessageModel::save() reads these to treat the save as a copy of $id.
		$input = $this->app()->getInput();
		$old   = [$input->get('task'), $input->get('id')];
		$input->set('task', 'save2copy');
		$input->set('id', $id);

		try {
			$result = (new CreateMessageTool($this->db))->execute(['fields' => $fields], $actor);
		} finally {
			$input->set('task', $old[0]);
			$input->set('id', $old[1]);
		}

		if ($result->isError) {
			throw new \RuntimeException('Copying message ' . $id . ' failed: ' . preg_replace('/^create_proclaim_message failed: /', '', (string) ($result->content[0]['text'] ?? '')));
		}

		return $this->msgWithExtra($result, ['copied_from' => $id]);
	}
}
