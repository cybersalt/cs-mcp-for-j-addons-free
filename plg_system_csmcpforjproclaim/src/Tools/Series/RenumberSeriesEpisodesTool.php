<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use CWM\Component\Proclaim\Administrator\Helper\CwmepisodenumberHelper;
use Joomla\CMS\User\User;

/**
 * Series → Actions → Renumber episodes (Proclaim 10.7.16): the preview, then
 * the renumber, through CwmepisodeauditModel::getRenumberPreview() and
 * renumberSeries(), the same model the admin screen and the REST endpoint
 * POST /v1/proclaim/series/{id}/renumber use. Gate as the REST endpoint:
 * Edit or Edit Own on Proclaim's messages; the model then refuses a series
 * holding messages the user can't see, can't edit or that are checked out,
 * and a fingerprint that no longer matches its plan. Proclaim logs the
 * renumber itself (COM_PROCLAIM_ACTION_LOG_SERIES_RENUMBERED). One stricter
 * than the REST endpoint: an account without core.manage (read rule "api")
 * gets no titles of unpublished messages, as in the other tools.
 */
final class RenumberSeriesEpisodesTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'renumber_proclaim_series_episodes'; }

	public function getDescription(): string
	{
		return 'Renumber a Proclaim series\' episodes (each message\'s studynumber) in one step, as Series → Actions → Renumber '
			. 'episodes does (Proclaim 10.7.16 or later). Without confirm it previews: every message with its current and new '
			. 'number, the number of changes, anything that blocks it, and a fingerprint. With confirm: true it renumbers; pass the '
			. 'preview\'s fingerprint so only what you saw is written (refused if the series changed since). Options: order "date" '
			. '(study date, default) or "ordering", start (first number, default 1), states (which of published, unpublished, '
			. 'archived to number; default all three; trashed messages are never numbered and others left out get no number). '
			. 'A combined number such as "5+6" keeps its size. confirm: true needs the preview\'s fingerprint. Needs Edit (or Edit Own) on Proclaim\'s messages, and edit rights on '
			. 'every message whose number changes. Find duplicates first with get_proclaim_episode_audit.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'series_id'   => ['type' => 'integer', 'minimum' => 1, 'description' => 'The series to renumber.'],
				'order'       => ['type' => 'string', 'enum' => ['date', 'ordering'], 'default' => 'date', 'description' => 'Number by study date (default) or by the messages\' ordering.'],
				'start'       => ['type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'The first episode number.'],
				'states'      => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived']], 'description' => 'Message states to number. Default all three.'],
				'fingerprint' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'description' => 'The fingerprint the preview returned (required with confirm). The renumber is refused if the plan changed since.'],
				'confirm'     => ['type' => 'boolean', 'description' => 'true renumbers; otherwise a preview.'],
			],
			'required'             => ['series_id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		// Overwrites studynumber on many messages at once; the old numbers survive only in the preview.
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	/** The REST API offers the same thing (POST series/{id}/renumber). */
	protected function pcHasRestEquivalent(): bool
	{
		return true;
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		if (!method_exists(CwmepisodenumberHelper::class, 'planRenumber')) {
			throw new \RuntimeException('Renumbering episodes needs Proclaim 10.7.16 or later. Update Proclaim, or change numbers one by one with update_proclaim_message (fields.studynumber).');
		}

		// SeriesController::renumber(): Edit or Edit Own on the message section.
		if (!$actor->authorise('core.edit', 'com_proclaim.message') && !$actor->authorise('core.edit.own', 'com_proclaim.message')) {
			throw new \RuntimeException('Permission denied: renumbering episodes needs Edit (or Edit Own) on Proclaim\'s message permissions.');
		}

		$seriesId = $this->requirePositiveInt($arguments, 'series_id');
		$series   = $this->pcRow('#__bsms_series', $seriesId);

		if ($series === null) {
			throw new \InvalidArgumentException('No Proclaim series with id ' . $seriesId . '. Call list_proclaim_series for the ids.');
		}

		$this->pcRequireCampusAccess($actor, $series, 'Series ' . $seriesId);

		$stateIds = ['published' => 1, 'unpublished' => 0, 'archived' => 2];
		$states   = [];

		foreach ((array) ($arguments['states'] ?? []) as $i => $state) {
			if (!\is_string($state) || !isset($stateIds[$state])) {
				throw new \InvalidArgumentException('states[' . $i . '] must be published, unpublished or archived.');
			}

			$states[] = $stateIds[$state];
		}

		$options = CwmepisodenumberHelper::renumberOptions(
			(string) ($arguments['order'] ?? 'date'),
			(int) ($arguments['start'] ?? 1),
			$states
		);

		/** @var \CWM\Component\Proclaim\Administrator\Model\CwmepisodeauditModel $model */
		$model   = $this->pcModel('Cwmepisodeaudit');
		$preview = $model->getRenumberPreview([$seriesId], $options)[$seriesId] ?? null;

		if ($preview === null) {
			throw new \InvalidArgumentException('No Proclaim series with id ' . $seriesId . ' that your account may see.');
		}

		$allStates = $this->pcSeesAllStates($actor);
		$blockers  = $this->safeBlockers((array) $preview['blockers'], $allStates);

		if (isset($preview['blockers']['access'])) {
			throw new \RuntimeException('Permission denied: ' . strip_tags((string) $preview['blockers']['access']));
		}

		if (($arguments['confirm'] ?? false) !== true) {
			return ToolResult::json($this->shape($seriesId, $preview['title'], $options, $preview['plan'], $preview['messages'], $preview['fingerprint'], $blockers, true, 0, $allStates) + [
				'note' => $preview['blockers'] !== []
					? 'This series can\'t be renumbered as it is (see blockers). Nothing was changed.'
					: ($preview['changes'] === 0 ? 'The series is already numbered this way. Nothing to change.' : 'Nothing was changed. Call again with confirm: true and this fingerprint to renumber.'),
			]);
		}

		if ($blockers !== []) {
			throw new \RuntimeException('Proclaim refused to renumber "' . $preview['title'] . '": ' . implode(' ', $blockers) . ' Nothing was changed.');
		}

		// Only the plan the caller saw is written: the preview's fingerprint is required.
		$fingerprint = $arguments['fingerprint'] ?? null;

		if (!\is_string($fingerprint) || !preg_match('/^[a-f0-9]{64}$/', $fingerprint)) {
			throw new \InvalidArgumentException('confirm: true needs the fingerprint the preview returned (64 hex characters). Call without confirm first.');
		}

		$outcome     = $model->renumberSeries($seriesId, $options, $fingerprint);
		$status      = (string) $outcome['status'];

		return match ($status) {
			'renumbered', 'unchanged' => ToolResult::json($this->shape($seriesId, (string) $outcome['title'], $options, (array) $outcome['plan'], (array) $outcome['messages'], $fingerprint, [], false, (int) $outcome['count'], $allStates)),
			'changed'                 => ToolResult::error('The series has changed since that preview, so nothing was renumbered. Preview it again.'),
			'blocked'                 => ToolResult::error('Proclaim refused to renumber "' . $outcome['title'] . '": ' . implode(' ', $this->safeBlockers((array) $outcome['blockers'], $allStates)) . ' Nothing was changed.'),
			'missing'                 => ToolResult::error('No Proclaim series with id ' . $seriesId . ' that your account may see.'),
			default                   => ToolResult::error('Renumbering failed, so Proclaim left the series as it was (its log names the error).'),
		};
	}

	/**
	 * Proclaim's blocker texts as plain text. Its "can't edit" and "checked out"
	 * texts list message titles; an account without Access Administration
	 * Interface (read rule "api") doesn't see unpublished titles anywhere else in
	 * these tools, so it gets the same texts without the titles.
	 *
	 * @return  array<string, string>
	 */
	private function safeBlockers(array $blockers, bool $allStates): array
	{
		$generic = [
			'edit'       => 'You cannot edit some of the messages whose numbers would change.',
			'checkedout' => 'Some of the messages whose numbers would change are checked out; check them in first.',
		];
		$out = [];

		foreach ($blockers as $kind => $text) {
			$out[$kind] = (!$allStates && isset($generic[$kind])) ? $generic[$kind] : strip_tags((string) $text);
		}

		return $out;
	}

	/** The REST endpoint's answer (SeriesController::renumberItem()). */
	private function shape(int $seriesId, string $title, array $options, array $plan, array $messages, string $fingerprint, array $blockers, bool $preview, int $renumbered, bool $allStates): array
	{
		$names = [1 => 'published', 0 => 'unpublished', 2 => 'archived', -2 => 'trashed'];
		$rows  = [];

		foreach ($plan as $step) {
			$message = $messages[$step['id']] ?? [];
			$rows[]  = [
				'id'       => (int) $step['id'],
				// As elsewhere in these tools, an account without Access Administration
				// Interface (read rule "api") doesn't see unpublished messages' titles.
				'title'    => ($allStates || \in_array((int) ($message['published'] ?? 0), [1, 2], true)) ? (string) ($message['studytitle'] ?? '') : '',
				'date'     => $message['studydate'] ?? null,
				'state'    => $names[(int) ($message['published'] ?? 0)] ?? (string) ($message['published'] ?? ''),
				'old'      => (string) $step['old'],
				'new'      => (string) $step['new'],
				'included' => (bool) $step['included'],
			];
		}

		return [
			'series_id'   => $seriesId,
			'series'      => $title,
			'preview'     => $preview,
			'options'     => ['order' => $options['order'], 'start' => $options['start'], 'states' => array_map(static fn (int $s): string => $names[$s] ?? (string) $s, $options['states'])],
			'fingerprint' => $fingerprint === '' ? null : $fingerprint,
			'changes'     => \count(array_filter($rows, static fn (array $row): bool => $row['old'] !== $row['new'])),
			'renumbered'  => $renumbered,
			'blockers'    => array_values($blockers),
			'messages'    => $rows,
		];
	}
}
