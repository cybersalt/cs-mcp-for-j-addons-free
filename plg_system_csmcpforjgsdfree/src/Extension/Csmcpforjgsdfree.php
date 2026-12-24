<?php
/**
 * @package     MCP for Google Structured Data
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjgsdfree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Google Structured Data MCP add-on plugin. Registers a tool set for Google Structured
 * Data (com_gsd), the schema.org extension by Tassos Marinos, free and Pro edition. What
 * only Pro has is in plg_system_csmcpforjgsdpro.
 *
 * What a content type takes is read from the vendor's own form files (GsdTypesTrait),
 * writes go through its model and table (GsdItemsTrait), and who may write which text
 * is decided in GsdTextTrait.
 */
final class Csmcpforjgsdfree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Orientation and checks
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Info\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Info\CheckPageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Info\GetComponentInfoTool::class,

		// Items
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items\CreateItemTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items\DeleteItemsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items\DuplicateItemTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items\GetItemTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items\ListItemsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items\SetItemStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Items\UpdateItemTool::class,

		// Content types and sources
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Mapping\ListContentTypesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Mapping\ListMappingOptionsTool::class,

		// Integrations
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Integrations\ListIntegrationsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Integrations\SetIntegrationTool::class,

		// Settings
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Settings\GetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjgsdfree\Tools\Settings\SetSettingsTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		/*
		 * This runs on EVERY request, for every enabled system plugin, before
		 * anything has a chance to check whether MCP for Joomla is present.
		 * Reading RegisterToolsEvent::EVENT_NAME when com_csmcpforj is missing
		 * would be a fatal "class not found" on every page, front end and admin.
		 * class_exists() returns false instead, so without the core component this
		 * plugin subscribes to nothing. Do not "simplify" this to a bare constant.
		 */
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
