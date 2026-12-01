<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\Kit;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;

/**
 * A package's "Client kit" screen: the files a developer adds to their
 * extension so customers can link it to this store for updates. Built by
 * Release Manager's own KitBuilder from the same inputs as the screen; the
 * screen sends them as a zip, the tool returns them as text. Nothing is
 * saved. Needs core.admin, as the screen's Download button does.
 */
final class BuildReleaseManagerClientKitTool extends AbstractTool
{
	use ReleaseManagerTrait;

	/** Files returned in full unless the call asks for others: the instructions and the snippets to paste. */
	private const DEFAULT_FILES = '#^(README\.md|snippets/.+)$#';

	public function getName(): string { return 'build_release_manager_client_kit'; }

	public function getDescription(): string
	{
		return 'Build the client kit for a Release Manager package, as its Client kit screen does: the files a developer adds to the '
			. 'extension sold in that package (a component, plugin or module) so customers can link their site to this store and get updates. '
			. 'Give package_id, ext_type, ext_element (com_x, mod_x, or the plugin element without plg_), ext_folder for a plugin, ext_client '
			. '(site/administrator) for a module, namespace (the manifest\'s <namespace>) and product (the name customers see). Returns every '
			. 'file\'s path and size, with the contents of README.md and the snippets; ask for other files by path in "files", or all:true. '
			. 'Nothing is saved. Needs Release Manager\'s Configure ACL & Options permission (core.admin), as the screen\'s Download button does.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'required' => ['package_id', 'ext_type', 'ext_element', 'namespace', 'product'],
			'properties' => [
				'package_id'  => ['type' => 'integer', 'minimum' => 1],
				'ext_type'    => ['type' => 'string', 'enum' => ['component', 'plugin', 'module']],
				'ext_element' => ['type' => 'string', 'description' => 'com_myextension, mod_myextension, or a plugin element such as myextension.'],
				'ext_folder'  => ['type' => 'string', 'description' => 'Plugin group, e.g. system. Plugins only.'],
				'ext_client'  => ['type' => 'string', 'enum' => ['site', 'administrator'], 'description' => 'Modules only. Default site.'],
				'namespace'   => ['type' => 'string', 'description' => 'The extension manifest\'s <namespace>, e.g. Acme\\Component\\Gallery.'],
				'product'     => ['type' => 'string', 'description' => 'Product name shown to customers.'],
				'files'       => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Paths (as listed) whose contents to return.'],
				'all'         => ['type' => 'boolean', 'description' => 'true returns every file\'s contents.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		// The Client kit screen's Download button needs core.admin (KitController::download()).
		if ($refusal = $this->requireReleaseManager($actor, 'core.admin')) {
			return $refusal;
		}

		\Joomla\CMS\Factory::getApplication()->bootComponent('com_csreleasemanager');

		$builder   = '\\Cybersalt\\Component\\CsReleaseManager\\Administrator\\Helper\\KitBuilder';
		$templates = JPATH_ADMINISTRATOR . '/components/com_csreleasemanager/kit/templates';

		if (!method_exists($builder, 'files') || !is_dir($templates)) {
			return ToolResult::error('This Release Manager has no client kit yet: update Release Manager.');
		}

		$packageId = (int) ($arguments['package_id'] ?? 0);
		$package   = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'title', 'extension_element', 'feed_key']))
				->from($this->db->quoteName('#__csrm_packages'))
				->where($this->db->quoteName('id') . ' = ' . $packageId)
		)->loadAssoc();

		if (!$package) {
			return ToolResult::error('Package ' . $packageId . ' not found.');
		}

		// The API application's root ends in /api; the kit needs the site's.
		$storeBase = (string) preg_replace('#/api/?$#', '', rtrim(Uri::root(), '/'));
		$params    = ComponentHelper::getParams('com_csreleasemanager');
		$support   = '\\Cybersalt\\Component\\CsReleaseManager\\Administrator\\Helper\\SupportHelper';

		$options = [
			'ext_type'        => (string) ($arguments['ext_type'] ?? ''),
			'ext_element'     => trim((string) ($arguments['ext_element'] ?? '')),
			'ext_folder'      => trim((string) ($arguments['ext_folder'] ?? '')),
			'ext_client'      => (string) ($arguments['ext_client'] ?? 'site'),
			// Whitespace (trim's default set), then leading/trailing backslashes, as the Client kit screen does.
			'namespace'       => trim(trim((string) ($arguments['namespace'] ?? '')), '\\'),
			'product'         => $this->csrmCleanText($arguments['product'] ?? ''),
			'store_base'      => $storeBase,
			'package_element' => (string) $package['extension_element'],
			'package_key'     => (string) ($package['feed_key'] ?? ''),
			'store_name'      => method_exists($support, 'storeName') ? (string) $support::storeName() : (string) $params->get('store_name', ''),
			'support'         => (string) $params->get('support_email', ''),
		];

		$errors = $builder::validate($options);

		if ($errors !== []) {
			return ToolResult::json(['ok' => false, 'errors' => $errors, 'note' => 'Nothing was built.'], true);
		}

		try {
			$files = $builder::files($options, $templates);
		} catch (\RuntimeException $e) {
			return ToolResult::error('Release Manager could not build the kit: ' . $e->getMessage());
		}

		$wanted   = array_map('strval', (array) ($arguments['files'] ?? []));
		$all      = !empty($arguments['all']);
		$listing  = [];
		$contents = [];

		foreach ($files as $path => $text) {
			$listing[] = ['path' => $path, 'bytes' => \strlen($text)];

			if ($all || \in_array($path, $wanted, true) || ($wanted === [] && preg_match(self::DEFAULT_FILES, $path))) {
				$contents[$path] = $text;
			}
		}

		$unknown = array_values(array_diff($wanted, array_keys($files)));

		$response = [
			'ok'           => true,
			'package'      => ['id' => (int) $package['id'], 'title' => (string) $package['title'], 'element' => (string) $package['extension_element']],
			'zip_name'     => preg_replace('/[^a-z0-9_.-]/i', '', $options['ext_element']) . '-account-link-kit.zip',
			'update_feed'  => $builder::feedUrl($options),
			'files'        => $listing,
			'contents'     => $contents,
		];

		if ($unknown !== []) {
			$response['not_in_kit'] = $unknown;
		}

		return ToolResult::json($response);
	}
}
