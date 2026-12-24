<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Settings;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\GsdToolBase;
use Joomla\CMS\User\User;

final class SetSettingsTool extends GsdToolBase
{
	public function getName(): string { return 'set_gsd_settings'; }

	public function getDescription(): string
	{
		return 'Changes the settings of Google Structured Data that both editions have: who the site is (type, names, description, logo, country, social profiles), breadcrumbs, and the general settings. Only what you send changes, for the whole site and right away; an empty text empties a setting. Going from Person to Organization asks for confirm: true when that makes stored contact points public. '
			. 'Example: {"site_name": "Harbour Books", "logo": "images/logo.png", "social_profiles": {"facebook": "https://www.facebook.com/harbourbooks"}}.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->gsSchema($this->gsSettingsSchema($this->gsSettings()) + ['confirm' => $this->gsConfirmSchema('which contact details would become public')]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->gsRequire($actor, 'core.edit');
		$sent = array_diff_key($arguments, ['confirm' => 1]);
		if ($sent === []) {
			$this->gsBad('Say what to change.');
		}
		$settings = $this->gsSettings();
		$config   = $this->gsConfigBase();
		$before   = $this->gsReadSettings($settings, $config);
		$will     = $this->gsApplySettings($sent, $settings, $config);
		$public   = $this->gsNewPublicContacts($config, $will);
		if ($public !== null) {
			$this->gsRequireConfirm($arguments, 'This makes contact details public. Everybody can read them ' . $public);
		}
		$this->gsSaveConfig($will);
		$after = $this->gsReadSettings($settings, $this->gsConfigBase());
		$notes = [];
		if (!empty($arguments['custom_code'])) {
			$notes[] = 'custom_code is stored, and version 6.2.3 does not print it on pages.';
		}
		if ($after['remove_joomla_breadcrumb_markup'] && $after['wait_for_page']) {
			$notes[] = 'remove_joomla_breadcrumb_markup does nothing while wait_for_page is on.';
		}
		if ($after['remove_joomla_breadcrumb_markup'] && !$after['breadcrumbs']) {
			$notes[] = 'remove_joomla_breadcrumb_markup does nothing while breadcrumbs is off.';
		}
		if (!$before['breadcrumbs'] && $after['breadcrumbs'] && $this->gsCleanerLacks($config, 'BreadcrumbList')) {
			$notes[] = 'Breadcrumbs are on again, and the list of the schema cleaner does not have BreadcrumbList. A page where Joomla or the template prints breadcrumbs of its own has them twice; BreadcrumbList on that list takes theirs out (set_gsd_schema_cleaner of MCP for Google Structured Data Pro, which replaces the whole list).';
		}
		if ($public !== null) {
			$notes[] = 'Everybody can now read contact details ' . $public;
		}

		return ToolResult::json(['ok' => true, 'changed' => $this->gsChanged($before, $after) ?: new \stdClass()] + ($notes !== [] ? ['notes' => $notes] : []));
	}
}
