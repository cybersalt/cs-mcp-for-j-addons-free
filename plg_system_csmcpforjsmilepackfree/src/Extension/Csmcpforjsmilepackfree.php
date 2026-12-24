<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Smile Pack MCP add-on plugin. Registers a tool set for Smile Pack (com_smilepack),
 * the module collection by Tassos Marinos, free and Pro edition. What only Pro has is
 * in plg_system_csmcpforjsmilepackpro.
 *
 * Settings of a module type come from one table (SmilepackFieldsTrait), modules are
 * saved with Joomla's own model (SmilepackModulesTrait), and who may write which text
 * is decided in SmilepackTextTrait.
 */
final class Csmcpforjsmilepackfree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Orientation and diagnostics
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Info\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Info\GetComponentInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Info\ListSmartTagsTool::class,

		// Modules
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules\CreateModuleTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules\DuplicateModuleTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules\GetModuleTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules\ListModulesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules\ListModuleTypesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules\UpdateModuleTool::class,

		// Pictures, panels and markers
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\AddAccordionItemsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\AddGalleryImagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\AddMapMarkerTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\RemoveItemsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\ReorderItemsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\UpdateAccordionItemTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\UpdateGalleryImageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items\UpdateMapMarkerTool::class,

		// Options
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Options\GetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Options\SetOptionsTool::class,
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
