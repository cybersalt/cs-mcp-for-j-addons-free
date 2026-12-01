<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\User;

/**
 * Saves a record the way Proclaim's REST API does (Joomla ApiController::save()
 * plus Proclaim's AbstractWritableController), in-process:
 *
 *   1. an update starts from the stored row and overlays what was passed (PATCH);
 *   2. stripProtectedFields(): no asset/checkout/modified_by, created_by only
 *      with core.admin, and without Edit State the record is saved unpublished
 *      and marked params.pending_review = 1 (Proclaim's review queue);
 *   3. the type's own preprocessing (LocationsController drops email_to,
 *      user_id, contact_id; SermonsController turns scripture/teacher lists
 *      into the subform shape; MediaController splits podcast_id);
 *   4. the model's form validates and filters the data (getForm + validate);
 *   5. the model saves it; the id in the model state says whether the row
 *      exists, whatever save() returned;
 *   6. one action-log entry (COM_PROCLAIM_ACTION_LOG_ITEM_ADDED/UPDATED).
 */
trait RecordWriteTrait
{
	/** The form's field names (top level and params.*), for refusing misspelt keys. */
	protected function formFieldNames(object $model): array
	{
		$form = $model->getForm([], false);

		if (!$form instanceof Form) {
			return [];
		}

		return array_column($this->pcFormFields($form), 0);
	}

	/** Type hook: adjust the data before validation (normalise lists, drop fields). */
	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		return $data;
	}

	/** Type hook: extra checks once the data is known (e.g. secrets only for Super Users). */
	protected function checkData(array $data, ?array $row, User $actor): void
	{
	}

	/**
	 * Validate + save. $fields = what the caller passed; $row = the stored row
	 * on update, null on create. Returns [id, messages].
	 */
	protected function saveRecord(array $fields, ?array $row, User $actor): array
	{
		$t     = $this->t();
		$model = $this->pcModel($t['model']);
		$known = $this->formFieldNames($model);

		// Fields the caller may never set, whatever the form says.
		$never = array_merge(['id', 'asset_id', 'checked_out', 'checked_out_time', 'modified_by', 'modified'], $t['drop']);

		$params = null;

		if (\array_key_exists('params', $fields)) {
			if (!\is_array($fields['params'])) {
				throw new McpException(-32602, 'params must be an object of option => value. Nothing was saved.');
			}

			$params = $fields['params'];
			unset($fields['params']);

			// Only the params keys the form defines, as Proclaim's admin and REST API
			// keep them. A free-form params field (media files, servers) takes any key there too.
			if ($known !== [] && !\in_array('params', $known, true)) {
				$formKeys = array_map(static fn (string $k): string => substr($k, 7), array_filter($known, static fn (string $k): bool => str_starts_with($k, 'params.')));
				$stored   = $row !== null ? (json_decode((string) ($row['params'] ?? ''), true) ?: []) : [];
				$extra    = [];

				foreach ($params as $key => $value) {
					if (!\in_array((string) $key, $formKeys, true) && (!\array_key_exists($key, $stored) || $stored[$key] !== $value)) {
						$extra[] = (string) $key;
					}
				}

				if ($extra !== []) {
					throw new McpException(-32602, 'Nothing was saved. Proclaim\'s ' . $t['label'] . ' form '
						. ($formKeys === [] ? 'has no params options' : 'has no params option named ' . implode(', ', $extra))
						. '. Call list_proclaim_fields with type "' . $this->type() . '" for the names.');
				}
			}
		}

		$unknown = [];

		foreach (array_keys($fields) as $key) {
			if (\in_array($key, $never, true)) {
				throw new McpException(-32602, $key . ' cannot be set through MCP (Proclaim\'s REST API refuses it too). Nothing was saved.');
			}

			if ($known !== [] && !\in_array($key, $known, true)) {
				$unknown[] = $key;
			}
		}

		if ($unknown !== []) {
			throw new McpException(-32602, 'Nothing was saved. Proclaim\'s ' . $t['label'] . ' form has no field named ' . implode(', ', $unknown)
				. '. Call list_proclaim_fields with type "' . $this->type() . '" for the field names.');
		}

		$data = $fields;

		if ($row !== null) {
			// PATCH: every stored column the caller didn't pass keeps its value.
			foreach ($row as $col => $value) {
				// A zero date ("not set") fails Proclaim's calendar fields; left out, the stored value stays.
				if (!\array_key_exists($col, $data) && !(\is_string($value) && str_starts_with($value, '0000-00-00'))) {
					$data[$col] = $value;
				}
			}

			$data['id'] = (int) $row['id'];
		} else {
			$data['id'] = 0;
		}

		if ($params !== null || ($row !== null && \array_key_exists('params', $row))) {
			$data['params'] = $this->mergeJsonPatch($row['params'] ?? '', $params ?? []);
		}

		// stripProtectedFields()
		unset($data['asset_id'], $data['checked_out'], $data['checked_out_time'], $data['modified_by']);

		// The form's Permissions tab: Joomla shows it only to core.admin.
		if (\array_key_exists('rules', $fields) && !$actor->authorise('core.admin', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: setting a record\'s permissions (rules) needs Configure ACL & Options on Proclaim. Nothing was saved.');
		}

		if (\array_key_exists('created_by', $fields) && !$actor->authorise('core.admin', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: setting created_by (creating on behalf of someone) needs Configure ACL & Options on Proclaim, as in Proclaim\'s REST API. Nothing was saved.');
		}

		$pending  = false;
		$canState = $this->canEditStateFor($actor, (int) ($row['id'] ?? 0));

		// Proclaim's publish task publishes any unpublished message or series whose
		// publish_up has passed, so a scheduled date is publishing (ArticleModel drops these too).
		if (!$canState) {
			foreach (['publish_up', 'publish_down', 'featured'] as $key) {
				if (\array_key_exists($key, $fields) && (string) $fields[$key] !== (string) ($row[$key] ?? '')) {
					throw new \RuntimeException('Permission denied: ' . $key . ' (scheduled or featured publishing) needs Edit State on Proclaim\'s ' . $t['label']
						. ' permissions. Leave it out: the ' . $t['label'] . ' will be saved unpublished and waiting for review. Nothing was saved.');
				}
			}
		}

		// On create always: a create that leaves published out gets the form's default (1).
		if (($row === null || \array_key_exists('published', $data)) && !$canState) {
			if (\array_key_exists('published', $fields) && (int) $fields['published'] !== 0) {
				throw new \RuntimeException('Permission denied: publishing needs Edit State on Proclaim\'s ' . $t['label'] . ' permissions. Leave published out: the '
					. $t['label'] . ' will be saved unpublished and waiting for review. Nothing was saved.');
			}

			$data['published'] = 0;
			$data['params']    = \is_array($data['params'] ?? null) ? $data['params'] : $this->mergeJsonPatch($data['params'] ?? '', []);
			$data['params']['pending_review'] = 1;
			$pending = true;
		}

		foreach ($t['drop'] as $col) {
			unset($data[$col]);
		}

		$data = $this->preprocessData($data, $row, $actor);
		$this->checkData($data, $row, $actor);

		// Proclaim's forms filter names and titles with "trim" only, and its front end prints
		// several unescaped (topic_text on the landing page, studytitle on the message pages).
		// A name is plain text, so HTML goes. Template code's "title" is its file name.
		$titleCol = $t['title'];

		if ($titleCol !== '' && $this->type() !== 'templatecode' && \array_key_exists($titleCol, $fields)) {
			$data[$titleCol] = trim(strip_tags(html_entity_decode((string) $data[$titleCol], ENT_QUOTES | ENT_HTML5, 'UTF-8')));

			if ($data[$titleCol] === '') {
				throw new McpException(-32602, $titleCol . ' is empty once HTML is removed. A ' . $t['label'] . '\'s name is plain text. Nothing was saved.');
			}
		}

		$this->app()->getInput()->set('jform', $data);

		$form = $model->getForm($data, false);

		if (!$form instanceof Form) {
			throw new \RuntimeException('Proclaim\'s ' . $t['label'] . ' form could not be loaded: ' . $this->pcModelErrors($model));
		}

		$valid = $model->validate($form, $data);

		if ($valid === false) {
			throw new McpException(-32602, 'Proclaim refused the data: ' . $this->pcModelErrors($model) . ' Nothing was saved.');
		}

		// validate() keeps only form fields; put back what the model reads outside the form.
		foreach (['id', 'published', 'params'] as $keep) {
			if (\array_key_exists($keep, $data) && !\array_key_exists($keep, $valid)) {
				$valid[$keep] = $data[$keep];
			}
		}

		// Stored params the form doesn't define (pending_review among them) stay.
		if (\is_array($data['params'] ?? null) && \is_array($valid['params'] ?? null)) {
			$valid['params'] = array_replace($data['params'], $valid['params']);
		}

		$valid = $this->afterValidate($valid, $data, $row, $actor);

		// A column the caller didn't pass keeps its stored value exactly. The
		// form's filters would otherwise re-filter it: filter="user_utc" reads
		// the stored UTC date as local time and shifts created/publish_up by the
		// user's offset on every update (Joomla's own API PATCH has this drift).
		if ($row !== null) {
			foreach ($row as $col => $value) {
				if (!\array_key_exists($col, $fields) && \array_key_exists($col, $valid) && !\in_array($col, ['id', 'params', 'published'], true)) {
					$valid[$col] = $value;
				}
			}
		}

		if ($row === null) {
			$valid = $this->fillNotNullColumns($valid, $t['table']);
		}

		$result = $this->saveAdminModel($model, $valid);
		$id     = $result['id'] > 0 ? $result['id'] : (int) ($row['id'] ?? 0);

		if ($row === null && $result['id'] <= 0) {
			throw new \RuntimeException('Proclaim did not save the ' . $t['label'] . ': ' . ($result['error'] !== '' ? $result['error'] : $this->pcModelErrors($model)));
		}

		if ($row !== null && !$result['ok']) {
			$reason = $result['error'] !== '' ? $result['error'] : $this->pcModelErrors($model);
			$after  = $this->pcRow($t['table'], (int) $row['id']) ?? [];
			$same   = array_diff_key($after, array_flip(['checked_out', 'checked_out_time'])) == array_diff_key($row, array_flip(['checked_out', 'checked_out_time']));

			// save() said no and nothing changed: a refusal, sometimes with only a queued message (CwmtemplateModel on the default template).
			if ($reason !== '' || $same) {
				$queued = $this->pcTakeQueuedMessages();

				throw new \RuntimeException('Proclaim did not save the ' . $t['label'] . ': '
					. trim($reason . ' ' . implode(' ', $queued)) . ($same ? ' Nothing was changed.' : ''));
			}
		}

		try {
			if (method_exists($model, 'checkin') && $id > 0) {
				$model->checkin($id);
			}
		} catch (\Throwable) {
		}

		// Waiting for review: clear the schedule so the publish task can't publish it unreviewed.
		if ($pending && $id > 0 && \array_key_exists('publish_up', $this->pcRow($t['table'], $id) ?? [])) {
			$this->db->setQuery(
				$this->db->getQuery(true)
					->update($this->db->quoteName($t['table']))
					->set($this->db->quoteName('publish_up') . ' = ' . $this->db->quote($this->db->getNullDate()))
					->where($this->db->quoteName('id') . ' = ' . (int) $id)
			)->execute();
		}

		$saved = $this->pcRow($t['table'], $id) ?? [];
		$title = $t['title'] !== '' ? (string) ($saved[$t['title']] ?? '') : '';
		$this->pcLog($row === null ? 'ADDED' : 'UPDATED', $title, $t['log'], $id);

		$messages = $this->pcTakeQueuedMessages();

		if ($pending) {
			// Only tables with a params column can carry Proclaim's pending_review mark.
			$messages[] = \array_key_exists('params', $saved)
				? 'Saved unpublished and marked for review, because your account does not have Edit State. It shows in Proclaim\'s control panel review count.'
				: 'Saved unpublished, because your account does not have Edit State. Someone with Edit State has to publish it.';
		}

		if (!$result['ok']) {
			$messages[] = 'Proclaim reported a problem after the row was stored: ' . ($result['error'] !== '' ? $result['error'] : $this->pcModelErrors($model));
		}

		return [$id, $messages];
	}

	/**
	 * Several Proclaim columns are NOT NULL without a default (locations'
	 * params, sortname1-3, metakey, metadata...). The admin form posts them as
	 * empty strings; a create that leaves them out makes Table::store() insert
	 * NULL, which strict-mode MySQL/MariaDB refuses. Give them the empty value.
	 */
	protected function fillNotNullColumns(array $valid, string $table): array
	{
		foreach ($this->db->getTableColumns($table, false) as $name => $col) {
			if ($name === 'id' || ($col->Null ?? 'YES') !== 'NO' || $col->Default !== null || (isset($valid[$name]) && $valid[$name] !== null)) {
				continue;
			}

			if (str_contains((string) ($col->Extra ?? ''), 'auto_increment')) {
				continue;
			}

			$type          = strtolower((string) $col->Type);
			$valid[$name]  = preg_match('/int|decimal|float|double/', $type) ? 0 : (str_contains($type, 'datetime') ? null : '');

			if ($valid[$name] === null) {
				unset($valid[$name]);
			}
		}

		return $valid;
	}

	/** Type hook after validate(): restore subform data the form dropped, etc. */
	protected function afterValidate(array $valid, array $data, ?array $row, User $actor): array
	{
		return $valid;
	}

	protected function canEditStateFor(User $actor, int $id): bool
	{
		$t = $this->t();

		return $actor->authorise('core.edit.state', $this->pcSectionAsset($t['section'], $t['table'], $id));
	}

	protected function fieldsSchema(): array
	{
		return [
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => 'Field => value, using the column names of Proclaim\'s ' . $this->t()['label'] . ' form. '
				. 'Call list_proclaim_fields with type "' . $this->type() . '" for the names, types and allowed values. '
				. 'params is an object patch (only the keys you pass change; null removes a key).',
		];
	}
}
