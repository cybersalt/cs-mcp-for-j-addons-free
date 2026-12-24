<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * JLogs (Web357): the tools for every feature of the free edition. They work on both
 * editions. What only the Pro edition has is in csmcpforjjlogspro, which shares no
 * tool name with this add-on.
 *
 * Read and tested with JLogs 1.0.9. It keeps nothing in the database: its screen lists
 * the files in Joomla's log folder and shows them, so the tools read the same files.
 */
final class Csmcpforjjlogsfree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\GetComponentInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\ListFilesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\ReadFileTool::class,
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\SearchFilesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\CountLevelsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\GetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools\SetOptionsTool::class,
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
