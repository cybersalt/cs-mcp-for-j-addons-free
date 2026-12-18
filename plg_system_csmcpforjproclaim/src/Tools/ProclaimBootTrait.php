<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * What every Proclaim tool shares: is Proclaim there, may this user do this,
 * and how a record is read, shaped and written.
 *
 * PROCLAIM'S OWN RULES, NOT OURS. Every permission check here copies a check
 * in Proclaim 10.7.9 and says where it comes from:
 *
 *   - Back end: Joomla's ComponentDispatcher asks core.manage on com_proclaim.
 *   - REST API: Proclaim 10.7.9 declares core.api ("Access Web Services").
 *     Which of the two opens the read tools is the site owner's choice (the
 *     plugin's "Who may read" option), because Proclaim's own write-up left it
 *     open (discussion #2420, decision 2).
 *   - Create/edit: SectionAccessTrait (com_proclaim.<section>, or the record's
 *     own asset when it has one) plus core.edit.own on created_by, the way
 *     FormController::allowEdit() does.
 *   - Campus: MultiCampusAccessTrait (a non-Super-User may only touch records
 *     whose access level is one of theirs) and the list models'
 *     CwmlocationHelper::applySecurityFilter().
 *   - Writes: AbstractWritableController::stripProtectedFields() (no asset,
 *     checkout or modified_by; created_by only with core.admin; without
 *     core.edit.state a record is saved unpublished and marked pending_review).
 *   - Action log: CwmactionlogHelper::log() with the same
 *     COM_PROCLAIM_ACTION_LOG_ITEM_* keys, which reads "(via API)" by itself.
 */
trait ProclaimBootTrait
{
	public function getCategory(): string
	{
		return 'proclaim';
	}

	protected function pcInstalled(): bool
	{
		return ComponentHelper::isInstalled('com_proclaim')
			&& class_exists(\CWM\Component\Proclaim\Administrator\Helper\CwmactionlogHelper::class);
	}

	protected function pcNotInstalledError(): ToolResult
	{
		return ToolResult::error(
			'Proclaim (com_proclaim) is not installed or not enabled on this site, so this tool has nothing to work on. '
			. 'Install Proclaim from https://github.com/Joomla-Bible-Study/Proclaim/releases, or switch off "System - MCP for Proclaim".'
		);
	}

	/**
	 * Boots Proclaim, loads its language and checks the actor is the request's
	 * identity. Proclaim's models and helpers read Factory::getApplication()->
	 * getIdentity(), so they must see the same user MCP for J authorised.
	 */
	protected function pcBoot(User $actor): void
	{
		if (!$this->pcInstalled()) {
			throw new \RuntimeException('Proclaim (com_proclaim) is not installed or not enabled on this site.');
		}

		$identity = $this->app()->getIdentity();

		if ($identity === null || (int) $identity->id !== (int) $actor->id) {
			throw new \RuntimeException('The signed-in user does not match the MCP user, so Proclaim\'s own checks would ask about the wrong account. Nothing was done.');
		}

		$this->bootComponent('com_proclaim');

		$lang = $this->app()->getLanguage();
		$lang->load('com_proclaim', JPATH_ADMINISTRATOR . '/components/com_proclaim')
			|| $lang->load('com_proclaim', JPATH_ADMINISTRATOR);
		$lang->load('com_proclaim.sys', JPATH_ADMINISTRATOR . '/components/com_proclaim')
			|| $lang->load('com_proclaim.sys', JPATH_ADMINISTRATOR);
	}

	/** "manage" (default), "api" or "both": the plugin's "Who may read" option. */
	protected function pcReadRule(): string
	{
		$plugin = PluginHelper::getPlugin('system', 'csmcpforjproclaim');
		$params = new Registry(\is_object($plugin) ? ($plugin->params ?? '') : '');
		$rule   = (string) $params->get('read_rule', 'manage');

		return \in_array($rule, ['manage', 'api', 'both'], true) ? $rule : 'manage';
	}

	/** Boot + the read gate. Every tool calls this (or pcRequireAdmin) first. */
	protected function pcRequireRead(User $actor): void
	{
		$this->pcBoot($actor);

		$manage = $actor->authorise('core.manage', 'com_proclaim');
		$api    = $actor->authorise('core.api', 'com_proclaim');

		$ok = match ($this->pcReadRule()) {
			'api'   => $api,
			'both'  => $api && $manage,
			default => $manage,
		};

		if (!$ok) {
			$need = match ($this->pcReadRule()) {
				'api'   => 'Access Web Services (core.api) on Proclaim',
				'both'  => 'both Access Administration Interface (core.manage) and Access Web Services (core.api) on Proclaim',
				default => 'Access Administration Interface (core.manage) on Proclaim',
			};

			throw new \RuntimeException(
				'Permission denied: this needs ' . $need . '. A Super User can grant it under Proclaim → Options → Permissions. '
				. '(Which permission opens these tools is set in System - MCP for Proclaim → "Who may read".)'
			);
		}

		// Access Web Services opens only what Proclaim's REST API offers. Everything
		// else copies a back-end screen, which sits behind core.manage.
		if (!$this->pcHasRestEquivalent() && !$manage) {
			throw new \RuntimeException(
				'Permission denied: this copies a screen of Proclaim\'s back end, so it needs Access Administration Interface (core.manage) on Proclaim. '
				. 'Access Web Services on Proclaim covers only what Proclaim\'s REST API offers. A Super User can grant it under Proclaim → Options → Permissions.'
			);
		}
	}

	/**
	 * Whether Proclaim's REST API offers the same thing (its 12 resources). Only
	 * those tools open with Access Web Services alone; the record bases override this.
	 */
	protected function pcHasRestEquivalent(): bool
	{
		return false;
	}

	/** core.manage on com_proclaim, for tools whose Proclaim screen needs it beyond the read gate. */
	protected function pcRequireManage(User $actor, string $what = 'this'): void
	{
		if (!$actor->authorise('core.manage', 'com_proclaim')) {
			throw new \RuntimeException('Permission denied: ' . $what . ' needs Access Administration Interface (core.manage) on Proclaim, as its screen in Proclaim does.');
		}
	}

	/** May see unpublished and trashed rows (the REST API shows published + archived only). */
	protected function pcSeesAllStates(User $actor): bool
	{
		return $actor->authorise('core.manage', 'com_proclaim');
	}

	/** core.admin on com_proclaim: Proclaim's Administration, Health, Setup, Permissions screens. */
	protected function pcRequireAdmin(User $actor, string $what = 'this'): void
	{
		$this->pcRequireRead($actor);

		if (!$actor->authorise('core.admin', 'com_proclaim')) {
			throw new \RuntimeException(
				'Permission denied: ' . $what . ' needs Configure ACL & Options (core.admin) on Proclaim, the same as Proclaim\'s own '
				. 'admin screen. A Super User can grant it under Proclaim → Options → Permissions.'
			);
		}
	}

	/** Global core.admin: what Proclaim's CwmadminController and template code ask for. */
	protected function pcRequireSuperUser(User $actor, string $what = 'this'): void
	{
		$this->pcRequireRead($actor);

		if (!$actor->authorise('core.admin')) {
			throw new \RuntimeException('Permission denied: ' . $what . ' is for Super Users only, the same as in Proclaim\'s admin.');
		}
	}

	/** The section asset create/edit are asked against (SectionAccessTrait::sectionAsset()). */
	protected function pcSectionAsset(string $section, string $table = '', int $id = 0): string
	{
		$asset = 'com_proclaim.' . $section;

		if ($id > 0 && $table !== '') {
			$assetId = (int) $this->db->setQuery(
				$this->db->getQuery(true)
					->select($this->db->quoteName('asset_id'))
					->from($this->db->quoteName($table))
					->where($this->db->quoteName('id') . ' = :id')
					->bind(':id', $id, ParameterType::INTEGER)
			)->loadResult();

			if ($assetId > 0) {
				$asset .= '.' . $id;
			}
		}

		return $asset;
	}

	/**
	 * Refuse a record whose access level the user doesn't have (MultiCampusAccessTrait),
	 * or that its Proclaim list doesn't show the user (pcRequireListVisible()). The
	 * record's type is read from $what ("Media file 12", "The target location").
	 */
	protected function pcRequireCampusAccess(User $actor, array $row, string $what): void
	{
		if ($actor->authorise('core.admin')) {
			return;
		}

		$access = (int) ($row['access'] ?? 0);

		if ($access && !\in_array($access, $actor->getAuthorisedViewLevels())) {
			throw new \RuntimeException($this->pcNotVisibleText($what, (int) ($row['id'] ?? 0)));
		}

		$type = $this->pcTypeFromLabel($what);

		if ($type !== null && (int) ($row['id'] ?? 0) > 0) {
			$this->pcRequireListVisible($actor, $type, (int) $row['id']);
		}
	}

	/**
	 * The one answer for a record this account may not see, whatever the reason
	 * (missing, access level, campus, state), so the wording never tells a
	 * hidden record from a missing one. Proclaim answers 404 the same way.
	 */
	protected function pcNotVisibleText(string $what, int $id = 0): string
	{
		$type = $this->pcTypeFromLabel($what);

		if ($type !== null && $id > 0) {
			return 'No Proclaim ' . $type['label'] . ' with id ' . $id . ' that your account may see.';
		}

		$what = (string) preg_replace('/^the\s+/i', '', trim($what));

		return 'No ' . lcfirst($what) . ' that your account may see.';
	}

	/** The ProclaimTypes::TYPES entry a "Media file 12" / "The target location" label names, or null. */
	protected function pcTypeFromLabel(string $what): ?array
	{
		$what  = strtolower(trim($what));
		$what  = str_starts_with($what, 'the target ') ? substr($what, 11) . ' ' : $what . ' ';
		$types = ProclaimTypes::TYPES;

		// Longest label first, so "message type 3" is not read as a message.
		uasort($types, static fn (array $a, array $b): int => \strlen((string) $b['label']) <=> \strlen((string) $a['label']));

		foreach ($types as $type) {
			if (str_starts_with($what, $type['label'] . ' ')) {
				return $type;
			}
		}

		return null;
	}

	/**
	 * The record must be one its Proclaim list shows this account, campus
	 * (location) filter included. Proclaim 10.7.16's REST API asks the same
	 * before it returns one record (Api\Controller\Trait\ItemVisibilityTrait:
	 * the list model, searched for "id:<id>", in every state). Super Users see
	 * every record. Answered as "no such record", as Proclaim answers 404.
	 *
	 * @param  array  $type  The ProclaimTypes::TYPES entry ('list' and 'label' are used).
	 */
	protected function pcRequireListVisible(User $actor, array $type, int $id): void
	{
		if ($actor->authorise('core.admin') || empty($type['list'])) {
			return;
		}

		try {
			$model = $this->pcModel((string) $type['list']);
			$model->setState('filter.search', 'id:' . $id);
			$model->setState('filter.published', '*');
			$visible = (int) $model->getTotal() > 0;
		} catch (\Throwable) {
			$visible = false;
		}

		// A RuntimeException, like the access-level refusal above: callers that skip
		// records the user can't see (catch \RuntimeException) skip these too.
		if (!$visible) {
			throw new \RuntimeException('No Proclaim ' . $type['label'] . ' with id ' . $id . ' that your account may see.');
		}
	}

	/**
	 * Of $ids, the ones this account may see (access level + its Proclaim list),
	 * with one list query instead of one per record: for tools that filter a
	 * whole set (pcRequireListVisible() per record would cost a query each).
	 * Super Users see every id. On any error, none.
	 *
	 * @param   array      $type  The ProclaimTypes::TYPES entry.
	 * @param   int[]      $ids
	 * @return  int[]
	 */
	protected function pcVisibleIds(User $actor, array $type, array $ids): array
	{
		$ids = array_values(array_unique(array_map('intval', $ids)));

		if ($ids === [] || $actor->authorise('core.admin')) {
			return $ids;
		}

		if (empty($type['list'])) {
			return [];
		}

		try {
			$model = $this->pcModel((string) $type['list']);
			$model->setState('filter.published', '*');
			$model->setState('list.start', 0);
			$model->setState('list.limit', 0);
			$levels  = array_map('intval', $actor->getAuthorisedViewLevels());
			$visible = [];

			foreach ((array) $model->getItems() as $item) {
				$item   = (array) $item;
				$access = (int) ($item['access'] ?? 0);

				if (!$access || \in_array($access, $levels, true)) {
					$visible[(int) ($item['id'] ?? 0)] = true;
				}
			}
		} catch (\Throwable) {
			return [];
		}

		return array_values(array_filter($ids, static fn (int $id): bool => isset($visible[$id])));
	}

	protected function pcRequireCreate(User $actor, string $section, string $label): void
	{
		if (!$actor->authorise('core.create', 'com_proclaim.' . $section)) {
			throw new \RuntimeException('Permission denied: creating a ' . $label . ' needs Create on Proclaim\'s ' . $label . ' permissions.');
		}
	}

	/**
	 * core.edit on the section (or the record's asset), or core.edit.own when
	 * the user created it: FormController::allowEdit() asked against the asset
	 * SectionAccessTrait picks.
	 */
	protected function pcRequireEdit(User $actor, string $section, string $table, array $row, string $label): void
	{
		$asset = $this->pcSectionAsset($section, $table, (int) $row['id']);

		if ($actor->authorise('core.edit', $asset)) {
			return;
		}

		// Edit Own counts for messages only: every other Proclaim controller asks
		// SectionAccessTrait::allowSectionEdit(), which "does not consider core.edit.own";
		// only CwmmessageController::allowEdit() falls back to it.
		if (
			$section === 'message'
			&& \array_key_exists('created_by', $row)
			&& (int) $row['created_by'] === (int) $actor->id
			&& (int) $actor->id > 0
			&& $actor->authorise('core.edit.own', $asset)
		) {
			return;
		}

		throw new \RuntimeException('Permission denied: editing this ' . $label . ' needs Edit' . ($section === 'message' ? ' (or Edit Own, for your own messages)' : '')
			. ' on Proclaim\'s ' . $label . ' permissions.');
	}

	protected function pcRequireEditState(User $actor, string $section, string $table, int $id, string $label): void
	{
		if (!$actor->authorise('core.edit.state', $this->pcSectionAsset($section, $table, $id))) {
			throw new \RuntimeException('Permission denied: publishing, unpublishing, archiving or trashing a ' . $label . ' needs Edit State on Proclaim\'s ' . $label . ' permissions.');
		}
	}

	protected function pcRequireDelete(User $actor, string $section, string $table, int $id, string $label): void
	{
		if (!$actor->authorise('core.delete', $this->pcSectionAsset($section, $table, $id))) {
			throw new \RuntimeException('Permission denied: deleting a ' . $label . ' needs Delete on Proclaim\'s ' . $label . ' permissions.');
		}
	}

	/** A Proclaim admin model (Cwmmessage, Cwmmessages, ...), request-independent. */
	protected function pcModel(string $name): object
	{
		return $this->getModel('com_proclaim', $name);
	}

	/** One row as an array, or null. $table is a #__bsms_* name. */
	protected function pcRow(string $table, int $id): ?array
	{
		$row = $this->db->setQuery(
			$this->db->getQuery(true)
				->select('*')
				->from($this->db->quoteName($table))
				->where($this->db->quoteName('id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->loadAssoc();

		return \is_array($row) ? $row : null;
	}

	protected function pcRequireNotCheckedOut(array $row, User $actor, string $what): void
	{
		$by = (int) ($row['checked_out'] ?? 0);

		if ($by > 0 && $by !== (int) $actor->id) {
			throw new \RuntimeException($what . ' is checked out (being edited) by user ' . $by . ' since ' . ($row['checked_out_time'] ?? '?')
				. '. Ask them to close it, or check it in from Proclaim\'s list screen, then try again. Nothing was changed.');
		}
	}

	/** Pick the named keys from a row, in that order; params-like JSON columns decoded. */
	protected function pcShape(array $row, array $fields): array
	{
		$out = [];

		foreach ($fields as $field) {
			if (!\array_key_exists($field, $row)) {
				continue;
			}

			$value = $row[$field];

			if (\in_array($field, ['params', 'metadata', 'social_links', 'platform_links', 'media', 'default_settings'], true) && \is_string($value)) {
				$decoded = $value !== '' ? json_decode($value, true) : [];
				$value   = \is_array($decoded) ? $decoded : $value;
			} elseif (\in_array($field, ['id', 'published', 'access', 'ordering', 'hits', 'plays', 'downloads', 'study_id', 'server_id', 'series_id', 'teacher', 'location_id', 'messagetype', 'created_by', 'checked_out'], true) && is_numeric($value)) {
				$value = (int) $value;
			}

			$out[$field] = $value;
		}

		return $out;
	}

	/** Remove every key whose name says it holds a secret, at any depth. */
	protected function pcRedactSecrets(mixed $value): mixed
	{
		if (!\is_array($value)) {
			return $value;
		}

		foreach ($value as $key => $item) {
			if (\is_string($key) && $this->pcIsSecretKey($key)) {
				$value[$key] = ($item === '' || $item === null || $item === []) ? '' : '[set, hidden]';
				continue;
			}

			$value[$key] = $this->pcRedactSecrets($item);
		}

		return $value;
	}

	protected function pcIsSecretKey(string $key): bool
	{
		return (bool) preg_match('/(pass(word)?|secret|token|api_?key|apikey|client_?id|private|credential|auth_?code|refresh|access_key|signature|smtp|hash)$|^(key|secret|password|token)/i', $key);
	}

	/** Site URL of a front-end view, or null when Proclaim has no such view for the type. */
	protected function pcSiteUrl(string $view, int $id): ?string
	{
		try {
			$path = Route::link('site', 'index.php?option=com_proclaim&view=' . $view . '&id=' . $id, false, Route::TLS_IGNORE, true);

			return $path !== '' ? $path : null;
		} catch (\Throwable) {
			return rtrim(Uri::root(), '/') . '/index.php?option=com_proclaim&view=' . $view . '&id=' . $id;
		}
	}

	/** One action-log entry, Proclaim's own key family (COM_PROCLAIM_ACTION_LOG_ITEM_ADDED/UPDATED/DELETED). */
	protected function pcLog(string $verb, string $title, string $logType, int $id): void
	{
		try {
			\CWM\Component\Proclaim\Administrator\Helper\CwmactionlogHelper::log(
				'COM_PROCLAIM_ACTION_LOG_ITEM_' . $verb,
				$title !== '' ? $title : '#' . $id,
				$logType,
				$id
			);
		} catch (\Throwable) {
			// Logging must never turn a write that landed into a reported failure.
		}
	}

	protected function pcLimit(array $arguments, int $default = 20, int $max = 100): int
	{
		return max(1, min($max, (int) ($arguments['limit'] ?? $default)));
	}

	protected function pcOffset(array $arguments): int
	{
		return max(0, (int) ($arguments['offset'] ?? 0));
	}

	/** 1 published, 0 unpublished, 2 archived, -2 trashed, from a word or a number. */
	protected function pcParseState(mixed $value): int
	{
		$map = ['published' => 1, 'publish' => 1, 'unpublished' => 0, 'unpublish' => 0, 'archived' => 2, 'archive' => 2, 'trashed' => -2, 'trash' => -2];

		if (\is_string($value) && isset($map[strtolower($value)])) {
			return $map[strtolower($value)];
		}

		if (is_numeric($value) && \in_array((int) $value, [1, 0, 2, -2], true)) {
			return (int) $value;
		}

		throw new \InvalidArgumentException('state must be one of published, unpublished, archived, trashed (or 1, 0, 2, -2).');
	}

	protected function pcStateName(int $state): string
	{
		return match ($state) {
			1       => 'published',
			0       => 'unpublished',
			2       => 'archived',
			-2      => 'trashed',
			default => (string) $state,
		};
	}

	/** Model errors as one line, translated. */
	protected function pcModelErrors(object $model): string
	{
		$out = [];

		if (method_exists($model, 'getErrors')) {
			foreach ((array) $model->getErrors() as $error) {
				$out[] = $error instanceof \Throwable ? $error->getMessage() : (string) $error;
			}
		}

		if ($out === [] && method_exists($model, 'getError')) {
			$out[] = (string) $model->getError();
		}

		$out = array_filter(array_map(static fn (string $m): string => Text::_($m), $out));

		return implode(' ', \array_slice(array_values($out), 0, 3));
	}

	/**
	 * Every field of a form as [name (group.field for params), fieldset, FormField],
	 * read from the form XML: Proclaim's forms put many fields outside any fieldset,
	 * so Form::getFieldsets() alone misses them.
	 */
	protected function pcFormFields(\Joomla\CMS\Form\Form $form): array
	{
		$out  = [];
		$seen = [];

		foreach ((array) $form->getXml()->xpath('//field[@name]') as $el) {
			$groups = [];

			foreach ((array) $el->xpath('ancestor::fields[@name]') as $fields) {
				$groups[] = (string) $fields['name'];
			}

			$group    = implode('.', $groups);
			$fieldset = $el->xpath('ancestor::fieldset[@name]');
			$name     = (string) $el['name'];
			$key      = $group !== '' ? $group . '.' . $name : $name;

			if (isset($seen[$key]) || $el->xpath('ancestor::form/fields[@name="filter" or @name="list"]')) {
				continue;
			}

			$field = $form->getField($name, $group !== '' ? $group : null);

			if ($field === false) {
				continue;
			}

			$seen[$key] = true;
			$out[]      = [$key, $fieldset ? (string) end($fieldset)['name'] : '', $field];
		}

		return $out;
	}

	/** Messages the model queued for the admin screen (warnings about images, locations...). */
	protected function pcTakeQueuedMessages(): array
	{
		$out = [];

		try {
			foreach ($this->app()->getMessageQueue(true) as $message) {
				$out[] = trim(strip_tags((string) ($message['message'] ?? ''))) . (isset($message['type']) ? ' (' . $message['type'] . ')' : '');
			}
		} catch (\Throwable) {
		}

		return array_values(array_filter($out, static fn (string $m): bool => $m !== '' && !str_starts_with($m, ' (')));
	}
}
