<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Config;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * Change HikaShop settings through HikaShop's own config->save(), which
 * writes only the keys it is given (REPLACE per key) and runs
 * onBeforeConfigSave / onAfterConfigSave for HikaShop's plugins.
 */
final class SetConfigTool extends AbstractTool
{
	use HikashopBootTrait;

	/** Keys HikaShop manages itself, or that change the edition / licence. */
	private const FORBIDDEN = ['version', 'level', 'installcomplete', 'Starter', 'Essential', 'Business', 'license', 'website', 'default_params'];

	/**
	 * Keys only a Super User may change: what may be uploaded and where files
	 * go (a changed list or folder could let a script in, or make paid
	 * downloads public), and which Joomla groups customers are put in.
	 */
	private const SUPER_USER_ONLY = '/(allow|upload|folder|path|group)/i';

	public function getName(): string { return 'set_hikashop_config'; }

	public function getDescription(): string
	{
		return 'Change HikaShop settings (HikaShop → Configuration) through HikaShop\'s own save. Only the keys you give change. '
			. 'A key that does not exist yet is refused unless create: true (a key nothing reads is usually a typo). '
			. 'HikaShop\'s access levels (acl_*), the version / edition keys and masked "••••" values are refused. '
			. 'Needs core.admin on HikaShop; keys about uploads, file folders and user groups need a Super User.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'values' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'config_namekey => new value (string or number).'],
				'create' => ['type' => 'boolean', 'description' => 'Allow keys that are not in #__hikashop_config yet. Default false.'],
			],
			'required'             => ['values'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'config', 'manage', function () use ($arguments, $actor): array {
			$values = (array) ($arguments['values'] ?? []);

			if ($values === []) {
				return ['ok' => false, 'error' => 'values is empty. Nothing was saved.'];
			}

			$db       = $this->db;
			$existing = $db->setQuery(
				$db->getQuery(true)->select(['config_namekey', 'config_value'])->from($db->quoteName('#__hikashop_config'))
					->whereIn($db->quoteName('config_namekey'), array_map('strval', array_keys($values)), \Joomla\Database\ParameterType::STRING)
			)->loadAssocList('config_namekey', 'config_value') ?: [];

			$existingLower = array_change_key_case(array_flip(array_map('strval', array_keys($existing))), CASE_LOWER);

			foreach ($values as $k => $v) {
				$k  = (string) $k;
				$kl = strtolower($k);

				// The table compares keys without case: "ACL_order_view" would overwrite acl_order_view.
				if (isset($existingLower[$kl]) && !\array_key_exists($k, $existing)) {
					return ['ok' => false, 'error' => '"' . $k . '" differs only in upper / lower case from an existing setting. Use its exact name (see get_hikashop_config). Nothing was saved.'];
				}

				// sample_ids_<type>: HikaShop's list of what its sample-data install made, which "remove sample data"
				// deletes with plain DELETEs; pointing it at real records would delete those.
				if (\in_array($kl, array_map('strtolower', self::FORBIDDEN), true) || preg_match('/^(menu_|params_)[0-9]+$/i', $k) || preg_match('/^sample_(ids_|credits)/i', $k)) {
					return ['ok' => false, 'error' => '"' . $k . '" is managed by HikaShop itself (install, edition, licence, menu or sample-data settings). Nothing was saved.'];
				}

				if (str_starts_with($kl, 'acl_')) {
					return ['ok' => false, 'error' => '"' . $k . '" is one of HikaShop\'s access levels. Change those in HikaShop → Configuration → Access level (or with MCP for HikaShop Pro\'s set_hikashop_access_levels). Nothing was saved.'];
				}

				if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $k)) {
					return ['ok' => false, 'error' => '"' . $k . '" is not a valid config key. Nothing was saved.'];
				}

				if (preg_match(self::SUPER_USER_ONLY, $k) && !$actor->authorise('core.admin')) {
					return ['ok' => false, 'error' => '"' . $k . '" decides what may be uploaded, where files are kept or which Joomla groups customers get, so only a Super User may change it. Nothing was saved.'];
				}

				if (!\array_key_exists($k, $existing) && empty($arguments['create'])) {
					return ['ok' => false, 'error' => '"' . $k . '" is not in HikaShop\'s configuration. Check the name with get_hikashop_config, or pass create: true. Nothing was saved.'];
				}

				if (\is_array($v) || \is_object($v)) {
					return ['ok' => false, 'error' => '"' . $k . '": give a string or number. Nothing was saved.'];
				}

				if ($this->hkIsMasked($v)) {
					return ['ok' => false, 'error' => '"' . $k . '" is a masked value ("••••"); send the real value or leave it out. Nothing was saved.'];
				}
			}

			$config = hikashop_config();
			$data   = $values;

			if ($config->save($data) === false) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the settings (a plugin stopped it). See hikashop_messages.'];
			}

			$after = $db->setQuery(
				$db->getQuery(true)->select(['config_namekey', 'config_value'])->from($db->quoteName('#__hikashop_config'))
					->whereIn($db->quoteName('config_namekey'), array_map('strval', array_keys($values)), \Joomla\Database\ParameterType::STRING)
			)->loadAssocList('config_namekey', 'config_value') ?: [];

			$changed = [];

			foreach ($values as $k => $v) {
				$changed[$k] = [
					'before' => $this->hkIsSecretKey((string) $k) ? ($existing[$k] ?? null ? $this->hkMask($existing[$k]) : null) : ($existing[$k] ?? null),
					'after'  => $this->hkIsSecretKey((string) $k) ? ($after[$k] ?? null ? $this->hkMask($after[$k]) : null) : ($after[$k] ?? null),
					'saved'  => isset($after[$k]) && (string) $after[$k] === (string) $v,
				];
			}

			$allSaved = !\in_array(false, array_column($changed, 'saved'), true);

			return ['ok' => $allSaved, 'changed' => $changed] + ($allSaved ? [] : ['note' => 'HikaShop changed or dropped some values on save (its own filtering); see "after".']);
		}, true);
	}
}
