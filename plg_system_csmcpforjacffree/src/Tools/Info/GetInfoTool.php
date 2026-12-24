<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Info;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class GetInfoTool extends AcfToolBase
{
	public function getName(): string { return 'get_acf_info'; }

	public function getDescription(): string
	{
		return 'Start here for Advanced Custom Fields by Tassos (extra types for Joomla custom fields): version, edition (free, Pro, or unknown when it cannot be read), which plugins are on, how many fields there are of each type and where, and what the free edition leaves out.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$types  = $this->acfAllTypes();
		$fields = $this->acfFieldRows($actor);
		$count  = static function (string $key) use ($fields): array {
			$n = array_count_values(array_map(static fn ($f) => (string) $f[$key], $fields));
			arsort($n);

			return $n;
		};
		$system = [];
		foreach (['acf' => 'system/acf', 'nrframework' => 'system/nrframework', 'tgeoip' => 'system/tgeoip'] as $element => $name) {
			$row           = $this->acfExtensionRow('plugin', $element, 'system');
			$system[$name] = $row === null ? 'not installed' : ((int) $row['enabled'] === 1 ? 'on' : 'switched off') . ', version ' . $this->acfRowVersion($row);
		}
		$edition = $this->acfEdition();

		return ToolResult::json(array_filter([
			'extension'          => 'Advanced Custom Fields (tassos.gr)',
			'version'            => $this->acfRowVersion($this->acfExtensionRow('plugin', 'acf', 'system')),
			'edition'            => $edition,
			'plugins'            => $system,
			'field_types_on'     => array_keys(array_filter($types, static fn ($on) => $on === true)),
			'field_types_off'    => array_keys(array_filter($types, static fn ($on) => $on === false)) ?: null,
			'field_types_not_installed' => array_keys(array_filter($types, static fn ($on) => $on === null)) ?: null,
			'fields'             => ['total' => count($fields), 'by_type' => $count('type') ?: new \stdClass(), 'by_context' => $count('context') ?: new \stdClass()],
			'pro_only'           => $edition !== 'free' ? null : 'The free edition has no address, chained fields, countdown, FAQ, gallery, module, PayPal, PHP and file upload fields, no publishing rules, and leaves out some options of the other types (list_acf_field_types names them).',
			'pro_tools'          => $edition !== 'Pro' ? null : 'What only Advanced Custom Fields Pro has (nine more field types, more options, galleries, publishing rules, location database) is in the add-on MCP for Advanced Custom Fields Pro.',
			'note'               => 'Counts are for the fields the account this AI app acts for may see.',
		], static fn ($v) => $v !== null));
	}

	protected function acfNeedsEnabled(): bool { return false; }
}
