<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * HikaShop 6.8's AI features in one read: the admin MCP server in the Mass action
 * plugin and the mass actions it offers as tools, the UCP plugin (agentic checkout
 * and its own MCP endpoint), WebMCP on shop pages, the OpenAI / ChatGPT product
 * feed, and AI Assist. Settings are changed with set_hikashop_plugin_settings and
 * save_hikashop_mass_action.
 */
final class GetAiStatusTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'get_hikashop_ai_status'; }

	public function getDescription(): string
	{
		return 'Where HikaShop\'s own AI features stand on this site (HikaShop 6.4+ / 6.8): the admin MCP server in the Mass action plugin '
			. '(on or off, its address, whether an API key is set, and the mass actions it offers as tools via the "On MCP request" trigger), '
			. 'the UCP plugin for AI shopping agents (on or off, its MCP endpoint, how many API keys, anonymous access, Google Pay), WebMCP tools '
			. 'on shop pages, the OpenAI / ChatGPT Shopping product feed (Business), and AI Assist in the editors. Secrets are never shown. '
			. 'No arguments.';
	}

	public function getInputSchema(): array { return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false]; }

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->hkRefuseArguments($arguments);

		return $this->hkExec($actor, 'plugins', 'view', function () use ($actor): array {
			$site = rtrim(\Joomla\CMS\Uri\Uri::root(), '/');
			$site = preg_replace('#/api$#', '', $site);

			$mass = $this->plugin('system', 'hikashopmassaction');
			$mp   = $mass['params'];
			// The plugin treats a missing mcp_enable as on (hikashopmassaction.php onAfterInitialise()).
			$mcpOn = $mass['installed'] && $mass['enabled'] && (!\array_key_exists('mcp_enable', $mp) || !empty($mp['mcp_enable']));
			$slug  = trim((string) ($mp['mcp_slug'] ?? 'hikashop-mcp'), '/');

			$tools = [];

			// HikaShop's own rule: mass actions are core.admin. Their names are listed only to those accounts.
			if ($actor->authorise('core.admin', 'com_hikashop') && $this->hkTableExists('massaction')) {
				foreach ($this->db->setQuery("SELECT massaction_id, massaction_name, massaction_table, massaction_published, massaction_triggers FROM #__hikashop_massaction WHERE massaction_triggers LIKE '%\"mcp\"%'")->loadAssocList() ?: [] as $r) {
					$triggers = $this->hkDecodeParams((string) $r['massaction_triggers']);
					$args     = null;

					foreach (\is_array($triggers) ? $triggers : [] as $t) {
						$t = (object) $t;

						if (($t->name ?? '') === 'mcp') {
							$args = array_map(static fn ($a) => (array) $a, (array) (((array) ($t->data ?? []))['args'] ?? []));
						}
					}

					if ($args !== null) {
						$tools[] = ['massaction_id' => (int) $r['massaction_id'], 'name' => $r['massaction_name'], 'table' => $r['massaction_table'], 'published' => (int) $r['massaction_published'], 'arguments' => $args];
					}
				}
			}

			$ucp     = $this->plugin('system', 'hikashop_ucp');
			$up      = $ucp['params'];
			$keys    = array_filter((array) ($up['api_keys'] ?? []), static fn ($k) => !empty(((array) $k)['key']));
			$ucpSlug = trim((string) ($up['mcp_slug'] ?? 'ucp-mcp'), '/');
			$ucpBase = trim((string) ($up['base_path'] ?? '/ucp/v1'), '/');

			$user = $this->plugin('system', 'hikashopuser');
			$feed = $this->plugin('hikashop', 'google_products');
			$fp   = $feed['params'];

			return [
				'hikashop'         => $this->hkEdition(),
				'admin_mcp_server' => [
					'what'          => 'HikaShop\'s own MCP server (Mass action plugin). Each tool is a mass action with the trigger "On MCP request".',
					'plugin'        => $mass['installed'] ? ['enabled' => $mass['enabled']] : 'not installed',
					'mcp_enabled'   => $mcpOn,
					'endpoint'      => $mcpOn ? $site . '/' . $slug : null,
					'api_key_set'   => !empty($mp['api_key']),
					'http_api'      => !empty($mp['api']),
					'tools'         => $actor->authorise('core.admin', 'com_hikashop') ? $tools : 'listed only for accounts with core.admin on HikaShop',
					'note'          => !empty($mp['api_key']) || !$mcpOn ? null : 'The MCP server is on but no API key is set: HikaShop warns API_KEY_NOT_SET on the trigger form.',
				],
				'ucp'              => [
					'what'            => 'Universal Commerce Protocol plugin: AI shopping agents browse and check out.',
					'plugin'          => $ucp['installed'] ? ['enabled' => $ucp['enabled']] : 'not installed',
					'rest_base'       => $ucp['installed'] && $ucp['enabled'] ? $site . '/' . $ucpBase : null,
					'mcp_enabled'     => $ucp['enabled'] && !empty($up['mcp_enabled']),
					'mcp_endpoint'    => $ucp['enabled'] && !empty($up['mcp_enabled']) ? $site . '/' . $ucpSlug : null,
					'api_keys'        => \count($keys),
					'allow_anonymous' => !empty($up['allow_anonymous']),
					'google_pay'      => !empty($up['gpay_enabled']) ? (string) ($up['gpay_environment'] ?? 'TEST') : false,
				],
				'webmcp'           => [
					'what'    => 'WebMCP tools in the visitor\'s browser (search, read products, add to cart with the shopper\'s OK).',
					'active'  => $user['installed'] && $user['enabled'],
					'note'    => 'Loaded on HTML pages of the shop by the "HikaShop user" system plugin (hikashopuser).',
				],
				'chatgpt_feed'     => [
					'what'     => 'OpenAI / ChatGPT Shopping product feed (Google Products plugin, Business edition).',
					'plugin'   => $feed['installed'] ? ['enabled' => $feed['enabled']] : 'not installed (Business edition)',
					// Plugin settings follow Joomla's rule for them: shown with access to the Plugins screen.
					'settings' => !$feed['installed'] ? null : ($actor->authorise('core.manage', 'com_plugins')
						? array_intersect_key($fp, array_flip(['openai_local_path', 'store_country', 'target_countries', 'openai_eligible_search', 'openai_eligible_checkout', 'openai_include_reviews']))
						: 'shown only to accounts with access to Joomla\'s Plugins screen'),
				],
				'ai_assist'        => [
					'available' => false,
					'note'      => 'HikaShop 6.8.5\'s AI Assist (generate / translate text, change views) only works on WordPress (it needs WordPress\'s AI client); on Joomla the AI app using these tools does that work.',
				],
			];
		});
	}

	/** A Joomla plugin's state and params (inside hkRun()). */
	private function plugin(string $folder, string $element): array
	{
		$row = $this->db->setQuery(
			'SELECT enabled, params FROM #__extensions WHERE type = \'plugin\' AND folder = ' . $this->db->quote($folder) . ' AND element = ' . $this->db->quote($element)
		)->loadAssoc();

		$params = $row ? json_decode((string) $row['params'], true) : null;

		return ['installed' => (bool) $row, 'enabled' => $row ? (bool) $row['enabled'] : false, 'params' => \is_array($params) ? $params : []];
	}
}
