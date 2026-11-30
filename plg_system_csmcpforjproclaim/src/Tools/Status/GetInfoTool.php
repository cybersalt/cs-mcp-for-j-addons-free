<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmcountHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmlocationHelper;
use CWM\Component\Proclaim\Administrator\Helper\CwmupgradeHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * What Proclaim is and how it is set up: the facts its control panel and its
 * REST info resource (InfoController / CwminfoModel) show, plus the counts the
 * control panel's quick icons show (CwmcountHelper, with the same campus mode
 * per table, so a campus user sees their own numbers).
 */
final class GetInfoTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	/** Table => CwmcountHelper location mode, as each list controller's getQuickIcon*() passes it. */
	private const COUNTS = [
		'messages'      => ['#__bsms_studies', 'location'],
		'media_files'   => ['#__bsms_mediafiles', 'study'],
		'teachers'      => ['#__bsms_teachers', 'access'],
		'series'        => ['#__bsms_series', 'location'],
		'topics'        => ['#__bsms_topics', null],
		'locations'     => ['#__bsms_locations', null],
		'message_types' => ['#__bsms_message_type', null],
		'servers'       => ['#__bsms_servers', 'location'],
		'podcasts'      => ['#__bsms_podcast', 'location'],
		'templates'     => ['#__bsms_templates', null],
		'template_code' => ['#__bsms_templatecode', null],
		'comments'      => ['#__bsms_comments', null],
		'playlists'     => ['#__bsms_playlists', null],
	];

	public function getName(): string { return 'get_proclaim_info'; }

	public function getDescription(): string
	{
		return 'Start here. What Proclaim is on this site: Proclaim version and database schema version (and whether the '
			. 'schema is behind), MCP for J and MCP for Proclaim versions, Joomla and PHP versions, record counts per type '
			. '(published, unpublished, archived, total; campus-filtered like Proclaim\'s control panel), messages waiting for '
			. 'review, Simple Mode, campus (location) filtering, whether the licence was accepted, and which permission opens '
			. 'the read tools. Next: check_proclaim_health for problems, list_proclaim_messages for content.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [],'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		// CwminfoModel::getItem() is what GET /v1/proclaim/info returns.
		$info    = $this->pcModel('Cwminfo')->getItem();
		$admin   = $this->pcAdminParams();
		$comp    = $this->pcComponentParams();
		$counts  = [];

		foreach (self::COUNTS as $key => [$table, $mode]) {
			try {
				$counts[$key] = [
					'published'   => CwmcountHelper::getCountByState($table, 1, $mode),
					'unpublished' => CwmcountHelper::getCountByState($table, 0, $mode),
					'archived'    => CwmcountHelper::getCountByState($table, 2, $mode),
					'trashed'     => CwmcountHelper::getCountByState($table, -2, $mode),
					'total'       => CwmcountHelper::getTotalCount($table, $mode),
				];
			} catch (\Throwable) {
				$counts[$key] = null;
			}
		}

		$schema = null;
		$behind = null;

		try {
			$schema = (string) $this->pcModel('Cwmadmin')->getSchemaVersion();
			$gap    = CwmupgradeHelper::isSchemaOutOfDate();
			$behind = $gap === null ? false : ['current' => $gap['current'], 'expected' => $gap['expected']];
		} catch (\Throwable) {
		}

		// The control panel shows the review count only to those who can publish (Cwmcpanel HtmlView).
		$pending = $actor->authorise('core.edit.state', 'com_proclaim')
			? CwmcountHelper::getPendingReviewCount('location')
			: null;

		$rule = $this->pcReadRule();

		return ToolResult::json([
			'proclaim_version'        => (string) ($info->version ?? ''),
			'schema_version'          => $schema,
			'schema_out_of_date'      => $behind,
			'mcp_for_j_version'       => $this->extVersion('package', 'pkg_csmcpforj') ?? $this->extVersion('component', 'com_csmcpforj'),
			'mcp_for_proclaim_version' => $this->extVersion('plugin', 'csmcpforjproclaim'),
			'joomla_version'          => JVERSION,
			'php_version'             => PHP_VERSION,
			'counts'                  => $counts,
			'counts_note'             => 'Counted the way Proclaim\'s control panel counts them, limited to the campuses and access levels your account can see.',
			'pending_review'          => $pending,
			'simple_mode'             => (int) $admin->get('simple_mode', 0) === 1,
			'campus_filtering'        => CwmlocationHelper::isEnabled(),
			'license_accepted'        => (string) $comp->get('license_accepted', '0') === '1',
			'setup_wizard_complete'   => (int) $admin->get('setup_wizard_complete', 0) === 1,
			'read_rule'               => [
				'value'       => $rule,
				'description' => match ($rule) {
					'api'   => 'The read tools need Access Web Services (core.api) on Proclaim.',
					'both'  => 'The read tools need both Access Administration Interface (core.manage) and Access Web Services (core.api) on Proclaim.',
					default => 'The read tools need Access Administration Interface (core.manage) on Proclaim.',
				},
				'set_in'      => 'Plugins → System - MCP for Proclaim → Who may read',
			],
		]);
	}

	private function extVersion(string $type, string $element): ?string
	{
		$db  = $this->db;
		$raw = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('manifest_cache'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = :type')
				->where($db->quoteName('element') . ' = :element')
				->bind(':type', $type)
				->bind(':element', $element)
		)->loadResult();

		if (!$raw) {
			return null;
		}

		$version = (new Registry((string) $raw))->get('version');

		return $version !== null ? (string) $version : null;
	}
}
