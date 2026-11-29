<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\Versions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

final class UpdateReleaseManagerPackageVersionTool extends AbstractTool
{
	use ReleaseManagerTrait;

	private const UPDATABLE = [
		'version', 'filename', 'sha256',
		'release_notes', 'release_date',
		'is_latest', 'is_stable',
		'min_joomla_version', 'max_joomla_version', 'min_php_version',
		'state',
	];

	public function getName(): string { return 'update_release_manager_package_version'; }

	public function getDescription(): string
	{
		return 'Update an existing cs-release-manager package version. Required: id. Only '
			. 'fields you supply are changed. Pass is_latest:1 to promote this row — '
			. 'cs-release-manager auto-unsets is_latest on the other versions of the same '
			. 'package. Changing filename without supplying sha256 re-computes sha256 from the '
			. 'new file, so the update feed never advertises the checksum of the old file. '
			. 'security sets Release Manager\'s "Security release" level (0 none, 1 Low, 2 Medium, 3 High, '
			. '4 Critical), sent in the update XML as <security> so Joomla shows a badge; left out, the '
			. 'stored level is kept. Needs Release Manager 1.17.0+. Text is cleaned the way Release '
			. 'Manager\'s edit screen cleans it.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'required' => ['id'],
			'properties' => [
				'id'                 => ['type' => 'integer'],
				'version'            => ['type' => 'string'],
				'filename'           => ['type' => 'string'],
				'sha256'             => ['type' => 'string'],
				'release_notes'      => ['type' => 'string'],
				'release_date'       => ['type' => 'string'],
				'is_latest'          => ['type' => 'integer', 'enum' => [0, 1]],
				'is_stable'          => ['type' => 'integer', 'enum' => [0, 1]],
				'min_joomla_version' => ['type' => 'string'],
				'max_joomla_version' => ['type' => 'string'],
				'min_php_version'    => ['type' => 'string'],
				'state'              => ['type' => 'integer', 'enum' => [0, 1, -2]],
				'security'           => $this->csrmSecuritySchema(),
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($refusal = $this->requireReleaseManager($actor, 'core.edit', array_key_exists('state', $arguments) ? 'core.edit.state' : '')) {
			return $refusal;
		}

		$id    = $this->requirePositiveInt($arguments, 'id');
		$model = $this->csrmModel('Packageversion');

		$existing = $model->getItem($id);
		if (!$existing || empty($existing->id)) {
			return ToolResult::error('Package version ' . $id . ' not found.');
		}

		$data = ['id' => $id];
		foreach (self::UPDATABLE as $key) {
			if (array_key_exists($key, $arguments)) {
				$data[$key] = $arguments[$key];
			}
		}

		$cleaned = $this->csrmCleanVersionFields($data);

		if ($cleaned['errors'] !== []) {
			return ToolResult::error('Nothing was changed: ' . implode(' ', $cleaned['errors']));
		}

		$data = $cleaned['data'];

		$securitySent = null;
		if (array_key_exists('security', $arguments)) {
			$security = $this->csrmSecurityLevel($arguments['security']);

			if ($security['error'] !== null) {
				return ToolResult::error('Nothing was changed: ' . $security['error']);
			}

			if (!$this->csrmHasVersionColumn('security')) {
				return ToolResult::error('Nothing was changed: this site\'s Release Manager has no security level on versions yet. It arrived in Release Manager 1.17.0: update Release Manager first, or leave security out.');
			}

			// 0, not null: Table::bind() skips nulls. PackageversionTable::check()
			// stores 0 as NULL, which is "not a security release".
			$data['security'] = $security['level'];
			$securitySent     = $security['level'];
		}

		if (isset($data['sha256'])) {
			$data['sha256'] = strtolower(trim((string) $data['sha256']));
			if ($data['sha256'] !== '' && !preg_match('/^[0-9a-f]{64}$/', $data['sha256'])) {
				return ToolResult::error('sha256 must be 64 hex characters. Nothing was changed.');
			}
		}

		$shaNote = null;
		if (array_key_exists('filename', $data) && !array_key_exists('sha256', $data)) {
			$hashed = $this->csrmHashVersionFile((int) $existing->package_id, (string) $data['filename']);
			if ($hashed['hash'] === null) {
				return ToolResult::error(
					'Nothing was changed: the sha256 of the new file could not be computed, and keeping '
					. 'the checksum of the old file would make Joomla reject the download. ' . $hashed['error']
				);
			}
			$data['sha256'] = $hashed['hash'];
			$shaNote        = 'sha256 re-computed from ' . $hashed['path'];
		}

		$result = $this->saveAdminModel($model, $data);
		if (!$result['ok'] && $result['error'] !== '') {
			$check = $model->getItem($id);
			if (!$check || empty($check->id)) {
				return ToolResult::error('cs-release-manager rejected the update: ' . $result['error']);
			}
		}

		if (isset($data['sha256'])) {
			$stored = $this->csrmStoredSha256($id);
			if ($stored !== $data['sha256']) {
				return ToolResult::error(
					'Package version ' . $id . ' was saved, but its stored sha256 is "' . $stored
					. '" rather than "' . $data['sha256'] . '".'
				);
			}
		}

		$response = [
			'ok'             => true,
			'id'             => $id,
			'fields_changed' => array_values(array_diff(array_keys($data), ['id'])),
		];

		if ($securitySent !== null) {
			$storedSecurity       = $this->csrmStoredSecurity($id);
			$response['security'] = $storedSecurity;

			if ($storedSecurity !== ($securitySent > 0 ? $securitySent : null)) {
				$response['ok']                 = false;
				$response['not_stored_as_sent'] = ['security' => ['sent' => $securitySent, 'stored' => $storedSecurity]];

				return ToolResult::json($response, true);
			}
		}
		if ($shaNote !== null) {
			$response['sha256']      = $data['sha256'];
			$response['sha256_note'] = $shaNote;
		}
		if (!$result['ok'] && $result['error'] !== '') {
			$response['post_save_warning'] = $result['error'];
		}
		return ToolResult::json($response);
	}
}
