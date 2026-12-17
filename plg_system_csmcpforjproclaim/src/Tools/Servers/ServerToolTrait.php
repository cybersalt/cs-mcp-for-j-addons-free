<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * What the server tools know about Proclaim's server add-ons
 * (admin/src/Addons/Servers/<Type>/<type>.xml).
 *
 * A server's params and media defaults are defined by its TYPE, not by the
 * server form: CwmserverController::typeFields()/setType() swap in the add-on's
 * <fields name="params"> and <fields name="media"> and CwmserverModel::
 * getAddonServerForm() loads them. So the type decides which keys a write may
 * set, and which of them are credentials:
 *
 *   - credential: Proclaim's ApiKey field type (YouTube api_key/client_secret,
 *     Vimeo access_token, Wistia api_token, Resi client_id/client_secret), any
 *     name that says secret/token/key, and what the OAuth and live flows store
 *     outside the form (oauth_token, oauth_refresh_token, access_token,
 *     live_stream_key). Never shown, only "set" / "not set". Writing one is for
 *     Super Users only, the same as Proclaim's Admin Center.
 *   - display only: the form's buttons and status panels (test_api,
 *     oauth_status, stream_key_display, notes). Nothing to save.
 *   - stored only: keys Proclaim writes itself (OAuth tokens, live stream ids).
 *     Never settable here.
 */
trait ServerToolTrait
{
	/** @var array<string, array> Field specs per type, per request. */
	private array $svFieldCache = [];

	protected function svValidType(string $type): string
	{
		$type = strtolower(trim($type));

		if ($type === '' || !preg_match('/^[a-z0-9_-]+$/', $type)) {
			throw new \InvalidArgumentException('type must be a server type key such as "youtube" or "local". Call list_proclaim_server_types for the list.');
		}

		return $type;
	}

	/** The add-on's XML through CwmserverModel::getConfig(), or null. */
	protected function svConfig(string $type): ?\SimpleXMLElement
	{
		$xml = $this->pcModel('Cwmserver')->getConfig($this->svValidType($type));

		return $xml instanceof \SimpleXMLElement ? $xml : null;
	}

	/**
	 * Every type, as CwmserversModel::getServerOptions() lists them for the type
	 * picker, plus "legacy", which the picker hides (existing servers only).
	 *
	 * @return array<string, array{type: string, name: string, description: string, new_servers: bool}>
	 */
	protected function svTypes(): array
	{
		$out = [];

		foreach ((array) ($this->pcModel('Cwmservers')->getServerOptions() ?: []) as $option) {
			$key       = strtolower((string) $option->name);
			$out[$key] = [
				'type'        => $key,
				'name'        => (string) $option->title,
				'description' => trim((string) $option->description),
				'new_servers' => true,
			];
		}

		if (($legacy = $this->svConfig('legacy')) !== null) {
			$out['legacy'] = [
				'type'        => 'legacy',
				'name'        => (string) $legacy->name,
				'description' => trim((string) $legacy->description),
				'new_servers' => false,
			];
		}

		ksort($out);

		return $out;
	}

	/** Field types that only show something on Proclaim's form (test buttons, status panels, notes). */
	protected function svDisplayOnly(string $fieldType): bool
	{
		return \in_array(strtolower($fieldType), ['note', 'spacer'], true)
			|| (bool) preg_match('/(testapi|oauthstatus|streamkey)$/i', $fieldType);
	}

	protected function svIsSecret(string $name, string $fieldType = ''): bool
	{
		return strtolower($fieldType) === 'apikey'
			|| $this->pcIsSecretKey($name)
			|| (bool) preg_match('/(^|_)(key|secret|token)$/i', $name);
	}

	/**
	 * The type's params and media fields: [group => [name => spec]].
	 * Labels are translated with the add-on's own language file, the way
	 * CwmserverModel::getAddonServerForm() loads it.
	 */
	protected function svFields(string $type): array
	{
		$type = $this->svValidType($type);

		if (isset($this->svFieldCache[$type])) {
			return $this->svFieldCache[$type];
		}

		$xml = $this->svConfig($type);

		if ($xml === null) {
			throw new \InvalidArgumentException('Proclaim has no server type "' . $type . '". Call list_proclaim_server_types for the list.');
		}

		$this->app()->getLanguage()->load('jbs_addon_' . $type, JPATH_ADMINISTRATOR . '/components/com_proclaim/src/Addons/Servers/' . ucfirst($type));

		$out = ['params' => [], 'media' => []];

		foreach (['params', 'media'] as $group) {
			foreach ((array) $xml->xpath('fields[@name="' . $group . '"]//field[@name]') as $field) {
				$name = (string) $field['name'];

				// legacy.xml defines mime_type twice (one per showon branch): the first wins.
				if (isset($out[$group][$name])) {
					continue;
				}

				$fieldType = (string) ($field['type'] ?: 'text');
				$fieldset  = $field->xpath('ancestor::fieldset[@name]');
				$spec      = [
					'name'     => $name,
					'type'     => strtolower($fieldType),
					'label'    => trim(strip_tags(Text::_((string) $field['label']))),
					'fieldset' => $fieldset ? (string) end($fieldset)['name'] : '',
				];

				if ((string) $field['required'] === 'true') {
					$spec['required'] = true;
				}

				if ((string) $field['default'] !== '') {
					$spec['default'] = (string) $field['default'];
				}

				if ((string) $field['showon'] !== '') {
					$spec['showon'] = (string) $field['showon'];
				}

				$options = [];

				foreach ($field->option as $option) {
					$options[] = ['value' => (string) $option['value'], 'text' => trim(strip_tags(Text::_(trim((string) $option))))];
				}

				if ($options !== []) {
					$spec['options'] = $options;
				}

				if ($this->svIsSecret($name, $fieldType)) {
					$spec['secret'] = true;
				}

				if ($this->svDisplayOnly($fieldType) || (string) $field['readonly'] === 'readonly' || (string) $field['readonly'] === 'true') {
					$spec['display_only'] = true;
				}

				$out[$group][$name] = $spec;
			}
		}

		return $this->svFieldCache[$type] = $out;
	}

	protected function svDecode(mixed $value): array
	{
		if (\is_array($value)) {
			return $value;
		}

		$decoded = \is_string($value) && $value !== '' ? json_decode($value, true) : [];

		return \is_array($decoded) ? $decoded : [];
	}

	protected function svIsBlank(mixed $value): bool
	{
		return $value === null || $value === '' || $value === [] || $value === false;
	}

	/** A server's params with every credential replaced by "set" / "not set". */
	protected function svSafeParams(array $params, string $type): array
	{
		try {
			$fields = $this->svFields($type)['params'];
		} catch (\Throwable) {
			$fields = [];
		}

		$out = [];

		foreach ($params as $key => $value) {
			$key = (string) $key;

			if ($this->svIsSecret($key, $fields[$key]['type'] ?? '')) {
				$out[$key] = $this->svIsBlank($value) ? 'not set' : 'set';
				continue;
			}

			$out[$key] = $this->pcRedactSecrets($value);
		}

		return $out;
	}

	/** Proclaim's add-on object for a type, or null. */
	protected function svAddon(string $type): ?object
	{
		try {
			return \CWM\Component\Proclaim\Administrator\Addons\CWMAddon::getInstance($this->svValidType($type));
		} catch (\Throwable) {
			return null;
		}
	}

	protected function svAdminUrl(string $query): string
	{
		return rtrim(Uri::root(), '/') . '/administrator/index.php?option=com_proclaim&' . $query;
	}

	/**
	 * Full server output: params without credentials, credential status, capabilities, YouTube connection.
	 * An account without Access Administration Interface (read rule "api") gets what Proclaim's REST
	 * API shows of a server (ServersController withholds params), so none of that.
	 */
	protected function svDecorate(array $shape, array $row, User $actor): array
	{
		$id   = (int) $row['id'];
		$type = strtolower((string) ($row['type'] ?? ''));

		if (!$this->pcSeesAllStates($actor)) {
			unset($shape['params'], $shape['media']);

			return $shape;
		}

		$params          = $this->svDecode($row['params'] ?? '');
		$shape['params'] = $this->svSafeParams($params, $type);
		$shape['media']  = $this->pcRedactSecrets($this->svDecode($row['media'] ?? ''));

		try {
			$fields = $this->svFields($type);
			$types  = $this->svTypes();

			$shape['type_name'] = $types[$type]['name'] ?? $type;

			$credentials = [];

			foreach ($fields['params'] as $name => $spec) {
				if (!empty($spec['secret']) && empty($spec['display_only'])) {
					$credentials[$name] = $this->svIsBlank($params[$name] ?? null) ? 'not set' : 'set';
				}
			}

			$shape['credentials'] = $credentials;
		} catch (\Throwable) {
			$shape['type_name'] = $type;
		}

		if ($type === 'legacy') {
			$shape['legacy_note'] = 'Legacy is the pre-10 server type, kept for old servers. Move its media onto real server types with migrate_proclaim_legacy_servers.';
		}

		$shape['media_file_count'] = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select('COUNT(*)')
				->from($this->db->quoteName('#__bsms_mediafiles'))
				->where($this->db->quoteName('server_id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->loadResult();

		$addon = $this->svAddon($type);

		if ($addon !== null) {
			$caps = [];

			foreach (['supportsStats' => 'platform_stats', 'supportsPlaylists' => 'playlists', 'supportsPlaylistWriteback' => 'playlist_writeback',
				'supportsConnectionTest' => 'connection_test', 'supportsDescriptionSync' => 'description_sync', 'supportsLiveEvents' => 'live_events',
				'supportsChapters' => 'chapters', 'supportsCaptions' => 'captions'] as $method => $label) {
				if (method_exists($addon, $method) && $addon->$method()) {
					$caps[] = $label;
				}
			}

			$shape['capabilities'] = $caps;
			$shape['platform_actions'] = array_values(array_diff($addon->getAjaxActions(), ['testApi']));
		}

		if ($type === 'youtube' && $addon !== null) {
			$quota = '\\CWM\\Component\\Proclaim\\Administrator\\Helper\\CwmyoutubeQuota';

			$shape['youtube'] = [
				'oauth_connected'       => (bool) $addon->isOAuthConnected($id),
				'oauth_client_set'      => !$this->svIsBlank($params['client_id'] ?? null) && !$this->svIsBlank($params['client_secret'] ?? null),
				'connect_url'           => $this->svAdminUrl('task=cwmserver.youtubeOAuth&server_id=' . $id),
				'edit_url'              => $this->svAdminUrl('task=cwmserver.edit&id=' . $id),
				'connect_note'          => 'Connecting is Google\'s consent screen, in a browser: a Super User signed in to the Joomla administrator opens connect_url '
					. '(or the server\'s edit screen, OAuth tab, Connect). It cannot be done over MCP. The OAuth client id and secret must be saved first. '
					. 'disconnect_proclaim_youtube removes the connection.',
				'quota_used_today'      => $quota::getUsedToday($id),
				'quota_daily_budget'    => $quota::getDailyBudget($id),
				'quota_remaining'       => $quota::getRemaining($id),
			];
		}

		return $shape;
	}

	/**
	 * Write rules for a server's type, params and media defaults. $data is the
	 * merged record (stored row + what was passed); $row is null on create.
	 */
	protected function svPrepareWrite(array $data, ?array $row, User $actor): array
	{
		$oldType = $row !== null ? strtolower((string) ($row['type'] ?? '')) : '';

		if (!\array_key_exists('type', $data) || trim((string) $data['type']) === '') {
			throw new \InvalidArgumentException('type is required: the server type key (youtube, local, vimeo, ...). Call list_proclaim_server_types for the list and each type\'s params. Nothing was saved.');
		}

		$type  = $this->svValidType((string) $data['type']);
		$types = $this->svTypes();

		if (!isset($types[$type])) {
			throw new \InvalidArgumentException('Proclaim has no server type "' . $type . '". Types: ' . implode(', ', array_keys($types)) . '. Nothing was saved.');
		}

		if ($type === 'legacy' && $oldType !== 'legacy') {
			throw new \InvalidArgumentException('"legacy" cannot be chosen for a server (Proclaim hides it from its type picker; it exists only for old servers). '
				. 'Pick a real type; to move a legacy server\'s media, use migrate_proclaim_legacy_servers. Nothing was saved.');
		}

		$data['type'] = $type;
		$fields       = $this->svFields($type);
		$isAdmin      = $actor->authorise('core.admin');
		$typeChanged  = $row !== null && $type !== $oldType;

		foreach (['params', 'media'] as $group) {
			$before = $this->svDecode($row[$group] ?? '');
			$after  = $this->svDecode($data[$group] ?? []);

			// media is a plain form field to the base save, so make it a patch too.
			if ($group === 'media' && $row !== null && \is_array($data['media'] ?? null)) {
				$after = $this->mergeJsonPatch($before, $data['media']);
			}

			if ($typeChanged) {
				// The type's form posts only its own fields, so the old type's keys
				// go; a key the caller passed (new or changed) is checked below.
				foreach (array_keys($after) as $key) {
					$passed = !\array_key_exists($key, $before) || $before[$key] !== $after[$key];

					if (!isset($fields[$group][$key]) && !$passed) {
						if ($group === 'params' && !$isAdmin && $this->svIsSecret((string) $key) && !$this->svIsBlank($after[$key])) {
							throw new \RuntimeException('Permission denied: changing this server\'s type removes its stored ' . $key
								. ', a credential, and changing credentials is for Super Users only. Nothing was saved.');
						}

						unset($after[$key]);
					}
				}
			}

			$changed = [];

			foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
				$key = (string) $key;

				// Set by the REST write rule (saved unpublished, waiting for review).
				if ($group === 'params' && $key === 'pending_review') {
					continue;
				}

				if (\array_key_exists($key, $after) && (!\array_key_exists($key, $before) || $before[$key] !== $after[$key])
					|| (!\array_key_exists($key, $after) && !$typeChanged)) {
					$changed[] = $key;
				}
			}

			foreach ($changed as $key) {
				$spec = $fields[$group][$key] ?? null;

				if ($spec === null) {
					if (\array_key_exists($key, $before)) {
						throw new \InvalidArgumentException($group . '.' . $key . ' is written by Proclaim itself (OAuth, live streaming or an older version), not by a save, so it cannot be set or removed here. Nothing was saved.');
					}

					throw new \InvalidArgumentException('A ' . $types[$type]['name'] . ' server has no ' . $group . ' field "' . $key . '". Its ' . $group . ' fields: '
						. implode(', ', array_keys(array_filter($fields[$group], static fn (array $s): bool => empty($s['display_only'])))) . '. Nothing was saved.');
				}

				if (!empty($spec['display_only'])) {
					throw new \InvalidArgumentException($group . '.' . $key . ' is a button or status panel on Proclaim\'s form, not a setting. Nothing was saved.');
				}

				if (!empty($spec['secret'])) {
					if (!$isAdmin) {
						throw new \RuntimeException('Permission denied: ' . $group . '.' . $key . ' is a credential, and setting server credentials is for Super Users only. Nothing was saved.');
					}

					if (\is_string($after[$key] ?? null) && \in_array(strtolower(trim($after[$key])), ['set', 'not set', '[set, hidden]'], true)) {
						throw new \InvalidArgumentException($group . '.' . $key . ': "' . $after[$key] . '" is the placeholder get_proclaim_server shows, not a value. Pass the real credential, or leave the key out to keep it. Nothing was saved.');
					}
				}

				if (isset($spec['options']) && \array_key_exists($key, $after) && !\is_array($after[$key])
					&& !\in_array((string) $after[$key], array_column($spec['options'], 'value'), true)) {
					throw new \InvalidArgumentException($group . '.' . $key . ' must be one of: ' . implode(', ', array_map(
						static fn (array $o): string => '"' . $o['value'] . '" (' . $o['text'] . ')',
						$spec['options']
					)) . '. Nothing was saved.');
				}
			}

			// Proclaim's own filters for what changed, from the type's form.
			if ($changed !== []) {
				$after = $this->svFilter($type, $group, $after, $changed);
			}

			$data[$group] = $after;
		}

		return $data;
	}

	/** Filters changed values through the type's own form (CwmserverModel::getAddonServerForm()). */
	private function svFilter(string $type, string $group, array $values, array $keys): array
	{
		try {
			$model = $this->pcModel('Cwmserver');
			$model->setState('cwmserver.type', $type);
			$model->getItem(0);
			$form = $model->getAddonServerForm();
		} catch (\Throwable) {
			$form = null;
		}

		if (!$form instanceof Form) {
			return $values;
		}

		$subset = array_intersect_key($values, array_flip($keys));

		if ($subset === []) {
			return $values;
		}

		$filtered = $form->filter([$group => $subset]);

		foreach ($subset as $key => $value) {
			if (isset($filtered[$group]) && \is_array($filtered[$group]) && \array_key_exists($key, $filtered[$group])) {
				$values[$key] = $filtered[$group][$key];
			}
		}

		return $values;
	}

	/** One server row and the read checks: exists, campus. */
	protected function svServerRow(int $id, User $actor): array
	{
		$row = $this->pcRow('#__bsms_servers', $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim server with id ' . $id . '. Call list_proclaim_servers for the ids.');
		}

		$this->pcRequireCampusAccess($actor, $row, 'Server ' . $id);

		return $row;
	}

	/**
	 * The permission Proclaim 10.7.16+ asks before an add-on action runs
	 * (CWMAddon::getAjaxActionScopes() + mayRunAjaxAction()), checked here first
	 * so a refusal says what is missing. "server": edit that server; "media":
	 * edit that media file; "content": create or edit in Proclaim; anything
	 * else, or an action with no scope: Super User. fetchStats is "content".
	 * On an older Proclaim, whose add-ons declare no scopes, the same rule is
	 * applied from this list, which copies 10.7.16's.
	 */
	protected function svRequireActionScope(User $actor, object $addon, string $action, array $server, ?array $media = null): void
	{
		$fallback = [
			'testApi' => 'server', 'disconnectOAuth' => 'server',
			'importChapters' => 'media', 'listCaptions' => 'media', 'downloadCaption' => 'media',
			'getVideoStatus' => 'admin',
		];

		if ($action === 'fetchStats') {
			$scope = 'content';
		} elseif (method_exists($addon, 'getAjaxActionScopes')) {
			// 10.7.16+: an action without a scope is for Super Users.
			$scope = (string) (((array) $addon->getAjaxActionScopes())[$action] ?? 'admin');
		} else {
			$scope = $fallback[$action] ?? 'content';
		}

		switch ($scope) {
			case 'server':
				$this->pcRequireEdit($actor, 'server', '#__bsms_servers', $server, 'server');
				break;

			case 'media':
				if ($media === null) {
					throw new \InvalidArgumentException($action . ' works on a media file: pass media_id.');
				}

				$this->pcRequireEdit($actor, 'mediafile', '#__bsms_mediafiles', $media, 'media file');
				break;

			case 'content':
				if (!$actor->authorise('core.create', 'com_proclaim') && !$actor->authorise('core.edit', 'com_proclaim')) {
					throw new \RuntimeException('Permission denied: ' . $action . ' needs Create or Edit on Proclaim, as its pickers on Proclaim\'s forms do.');
				}
				break;

			default:
				if (!$actor->authorise('core.admin')) {
					throw new \RuntimeException('Permission denied: ' . $action . ' is for Super Users only, as in Proclaim.');
				}
		}
	}

	/**
	 * Runs one add-on action the way CWMAddon::handleAjaxRequest() does for
	 * CwmserverController::addonAjax(): the request carries the arguments,
	 * stray vendor output is swallowed, the add-on's array is the answer.
	 */
	protected function svRunAction(object $addon, string $action, array $input): array
	{
		$request = $this->app()->getInput();

		foreach ($input as $key => $value) {
			$request->set($key, $value);
			$request->post->set($key, $value);
		}

		$level = ob_get_level();
		ob_start();

		try {
			$result = $addon->handleAjaxAction($action);
		} catch (\Throwable $e) {
			$result = ['success' => false, 'error' => $e->getMessage()];
		} finally {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}
		}

		return $this->svScrub(\is_array($result) ? $result : ['success' => false, 'error' => 'The add-on returned no result.']);
	}

	/** Strip absolute server paths from text before it leaves the site. */
	protected function svScrub(mixed $value): mixed
	{
		if (\is_array($value)) {
			foreach ($value as $k => $v) {
				$value[$k] = (\is_string($k) && $this->svIsSecret($k)) ? ($this->svIsBlank($v) ? '' : '[set, hidden]') : $this->svScrub($v);
			}

			return $value;
		}

		if (!\is_string($value)) {
			return $value;
		}

		foreach ([JPATH_ROOT, str_replace('\\', '/', JPATH_ROOT)] as $root) {
			$value = str_ireplace($root, '[site root]', $value);
		}

		// An API key in a URL an error message quotes (Google's ?key=...).
		return (string) preg_replace('/([?&](key|access_token|client_secret)=)[^&\s"\']+/i', '$1[hidden]', $value);
	}
}
