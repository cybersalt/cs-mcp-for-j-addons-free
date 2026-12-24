<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Fix 404 Error Links (Web357): the tools for every feature of the free edition.
 * They work on both editions. The Pro features are in csmcpforjfix404pro, which
 * shares no tool name with this add-on.
 *
 * Read and tested with Fix 404 Error Links 3.0.9. Its ajax plugin prints its answers
 * and ends the request, so the tools work on the extension's tables and options
 * themselves; Fix404RulesTrait copies how its redirects match.
 */
final class Csmcpforjfix404free extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\GetComponentInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\GetDashboardTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\TestAddressTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\ListErrorLogsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\DeleteErrorLogsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\ClearErrorLogsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\ListRedirectsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\GetRedirectTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\CreateRedirectTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\UpdateRedirectTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\SetRedirectStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\MoveRedirectTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\DeleteRedirectsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\ClearRedirectsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\ExportRedirectsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\ImportRedirectsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\ImportCoreRedirectsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\GetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfix404free\Tools\SetSettingsTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		// Without MCP4J the event class does not exist; the site must keep working.
		if (!class_exists(RegisterToolsEvent::class)) {
			return [];
		}

		return [RegisterToolsEvent::EVENT_NAME => 'onRegisterTools'];
	}

	public function onRegisterTools(RegisterToolsEvent $event): void
	{
		$registry = $event->getRegistry();
		$db       = $this->getDatabase();

		foreach (self::TOOLS as $toolClass) {
			$registry->register(new $toolClass($db));
		}
	}

	public static function getToolClasses(): array
	{
		return self::TOOLS;
	}
}
