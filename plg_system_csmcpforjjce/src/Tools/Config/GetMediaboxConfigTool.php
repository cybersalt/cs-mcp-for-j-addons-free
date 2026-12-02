<?php
/**
 * @package     MCP for JCE
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjce\Tools\Config;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceBootTrait;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceSettingsTrait;
use Joomla\CMS\User\User;

/**
 * JCE's Mediabox screen: the JCE MediaBox plugin's settings.
 */
final class GetMediaboxConfigTool extends AbstractTool
{
	use JceBootTrait;
	use JceSettingsTrait;

	public function getName(): string { return 'get_jce_mediabox_config'; }

	public function getDescription(): string
	{
		return 'Return the JCE MediaBox settings from JCE\'s Mediabox screen (the lightbox that opens images '
			. 'and media in a popup): theme, transition speed, overlay, size, close button, swipe, icons, which '
			. 'components and menu items it runs on, and the legacy lightbox/shadowbox support. Each with its '
			. 'value, label, default and allowed choices. Change them with set_jce_mediabox_config. Only when '
			. 'the JCE MediaBox plugin (plg_system_jcemediabox) is installed; it is a separate download from '
			. 'joomlacontenteditor.net. Needs JCE\'s Access Component and Mediabox permissions. Read-only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'read'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->jceRequireRights($actor, ['core.manage', 'jce.mediabox']);

		if ($this->jceAdminBase() === null) {
			return $this->jceNotInstalledError();
		}

		$fields = $this->jceMediaboxFields();
		$row    = $this->jceExtensionRow('plugin', 'jcemediabox', 'system');

		if ($fields === null || $row === null) {
			return ToolResult::json([
				'ok'    => false,
				'error' => 'JCE MediaBox (plg_system_jcemediabox) is not installed on this site, so JCE\'s Mediabox '
					. 'screen has nothing to configure. It is a free separate download from joomlacontenteditor.net.',
			], true);
		}

		$values = [];

		foreach ($fields as $name => $spec) {
			$values[$name] = \array_key_exists($name, $row['params']) ? $row['params'][$name] : $spec['default'];
		}

		return ToolResult::json([
			'ok'       => true,
			'enabled'  => $row['enabled'],
			'values'   => $values,
			'settings' => $this->jceDescribeFields($fields),
			'note'     => $row['enabled'] ? 'The plugin is enabled.' : 'The plugin is installed but disabled, so these '
				. 'settings do nothing until it is enabled (core MCP for J set_extension_enabled).',
		]);
	}
}
