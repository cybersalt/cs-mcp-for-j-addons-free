<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Failed Login Attempts (Web357): the tools for every feature of the free edition.
 * They work on both editions. The Pro features are in csmcpforjfailedloginspro, which
 * shares no tool name with this add-on.
 *
 * Read and tested with Failed Login Attempts 2.7.8. The tools work on its tables and
 * options themselves, because its clean-up of old entries runs only in the administrator
 * and the command line, and MCP4J runs in Joomla's API.
 */
final class Csmcpforjfailedloginsfree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\GetComponentInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\GetSummaryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\CheckAccessTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\ListLogTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\DeleteLogEntriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\ClearLogTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\RunLogCleanupTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\EraseStoredPasswordsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\ListBlockedIpsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\BlockIpTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\BlockLoggedIpsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\UpdateBlockedIpTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\UnblockIpsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\ListBlockedUsersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\UnblockUsersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\GetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\SetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\SetBlockPageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools\FixPluginOrderTool::class,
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
