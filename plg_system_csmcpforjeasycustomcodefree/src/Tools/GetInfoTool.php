<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class GetInfoTool extends EasycustomcodeToolBase
{
	protected const ALWAYS = true;

	private const PLUGINS = [
		['system', 'easycustomcode', 'Prints the codes in the site\'s pages. When it is off, no code runs.'],
		['installer', 'easycustomcode', 'Adds the licence key when updates are downloaded.'],
		['system', 'web357framework', 'Shared by all Web357 extensions; holds the licence key.'],
	];

	public function getName(): string { return 'get_easycustomcode_info'; }

	public function getDescription(): string
	{
		return 'What Easy Custom Code (Web357) is on this site: installed or not, version, free or Pro edition, its plugins, whether a licence key is set (never the key itself), how many codes are stored and run, and what each type can do. Use it first. All Easy Custom Code tools are for Super Users only.';
	}

	public function getInputSchema(): array { return $this->ecSchema([]); }
	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row = $this->ecComponent();
		if ($row === null) {
			return ToolResult::json(['installed' => false, 'note' => 'Easy Custom Code (com_easycustomcode, by Web357) is not installed on this site.']);
		}
		$plugins = [];
		foreach (self::PLUGINS as [$folder, $element, $what]) {
			$plugin    = $this->ecExtension('plugin', $element, $folder);
			$plugins[] = ['plugin' => $folder . '/' . $element, 'status' => $plugin === null ? 'missing' : ((int) $plugin['enabled'] === 1 ? 'on' : 'off'), 'purpose' => $what];
		}
		$framework = json_decode((string) ($this->ecExtension('plugin', 'web357framework', 'system')['params'] ?? ''), true);
		$edition   = $this->ecEdition();
		$info      = [
			'installed'       => true,
			'enabled'         => (int) $row['enabled'] === 1,
			'version'         => $this->ecVersion(),
			'edition'         => $edition === 'unknown' ? 'could not be read' : $edition,
			'plugins'         => $plugins,
			'licence_key_set' => is_array($framework) && is_string($framework['apikey'] ?? null) && trim($framework['apikey']) !== '',
		];
		if ((int) $row['enabled'] !== 1) {
			$info['note'] = 'The component is switched off in Joomla, but that does not stop its codes: only the system plugin does.';
		}
		try {
			$this->ecRequireTable();
			$rows           = $this->ecRows();
			$info['assets'] = ['stored' => count($rows), 'published' => count(array_filter($rows, static fn ($r) => $r['published'] === 1)), 'run_on_the_site' => $this->ecPrints() ? count($this->ecRunning($rows)) : 0];
		} catch (\Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException $e) {
			$info['problem'] = $e->getMessage();
		}
		$info['types_and_positions'] = self::POSITIONS;
		$info['limits']              = ($edition === 'free' ? 'The free edition holds one asset and has no page rules. ' : '')
			. 'CSS up to 128 KB, everything else up to 512 KB. Codes run on the pages of the site only, never in the administrator, so a broken page does not stop these tools. PHP is never run. There are no dates, user groups or old versions.';
		$info['may_store_scripts']   = $this->ecMayRaw();
		$info['screen']              = 'Components → Easy Custom Code (administrator/index.php?option=com_easycustomcode)';

		return ToolResult::json($info);
	}
}
