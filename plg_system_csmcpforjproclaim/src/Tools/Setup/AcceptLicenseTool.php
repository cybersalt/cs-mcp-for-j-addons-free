<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\Cwmparams;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * The licence page's "I Acknowledge and Accept" (CwmlicenseController::accept()
 * → Cwmparams::setCompParams(['license_accepted' => '1'])). Proclaim's
 * Dispatcher sends every admin screen to that page until it is done, so it is
 * a real gate. Proclaim asks only for admin access; this asks for a Super User
 * and confirm, because it accepts terms for the site's owner (stricter on purpose).
 */
final class AcceptLicenseTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;

	public function getName(): string { return 'accept_proclaim_license'; }

	public function getDescription(): string
	{
		return 'Acknowledge Proclaim\'s licence terms for this site, as the "I Acknowledge and Accept" button on Proclaim\'s '
			. 'first screen does; until then every Proclaim admin screen redirects to that page. Without confirm it returns the '
			. 'terms to show the site owner (GPL for Proclaim; Fancybox is free for non-profit/ministry use only, commercial '
			. 'sites need a Fancybox licence). With confirm: true it records the acceptance. Super Users only. Logged in '
			. 'Joomla\'s action log.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['confirm' => ['type' => 'boolean', 'description' => 'true once the site owner has read and accepts the terms.']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireSuperUser($actor, 'Accepting Proclaim\'s licence');

		$accepted = (string) $this->pcComponentParams()->get('license_accepted', '0') === '1';
		$terms    = [];

		// The text of Proclaim's licence page (tmpl/cwmlicense/default.php).
		foreach (['JBS_LICENSE_PROCLAIM_DESC', 'JBS_LICENSE_FANCYBOX_DESC', 'JBS_LICENSE_MIT_DESC'] as $key) {
			$terms[] = trim(html_entity_decode(strip_tags(Text::_($key)), ENT_QUOTES, 'UTF-8'));
		}

		if ($accepted) {
			return ToolResult::json(['ok' => true, 'changed' => false, 'license_accepted' => true, 'terms' => $terms]);
		}

		if (($arguments['confirm'] ?? false) !== true) {
			return ToolResult::json([
				'ok'               => false,
				'license_accepted' => false,
				'terms'            => $terms,
				'next'             => 'Show these terms to the site owner. If they accept, call accept_proclaim_license with confirm: true. Nothing was changed.',
			], true);
		}

		Cwmparams::setCompParams(['license_accepted' => '1']);

		if ((string) $this->pcComponentParams()->get('license_accepted', '0') !== '1') {
			throw new \RuntimeException('Proclaim did not record the acceptance. Nothing changed.');
		}

		$this->pcAdminLog('Licence terms acknowledged', 'licence', 'index.php?option=com_proclaim&view=cwmlicense');

		return ToolResult::json(['ok' => true, 'changed' => true, 'license_accepted' => true, 'terms' => $terms]);
	}
}
