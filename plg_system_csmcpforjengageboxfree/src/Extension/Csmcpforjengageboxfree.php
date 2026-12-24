<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * EngageBox MCP add-on plugin. Registers a tool set for EngageBox (com_rstbox), the
 * popup extension by Tassos Marinos, free and Pro edition. What only Pro has is in
 * plg_system_csmcpforjengageboxpro.
 *
 * Settings of a popup come from one table (EngageboxFieldsTrait), writes go through
 * EngageBox's own model and table (EngageboxPopupsTrait), and who may write which
 * text is decided in EngageboxTextTrait.
 */
final class Csmcpforjengageboxfree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Orientation and diagnostics
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Info\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Info\GetComponentInfoTool::class,

		// Popups
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\CreatePopupTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\DeletePopupsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\DuplicatePopupTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\ExportPopupsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\GetButtonCodeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\GetPopupTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\ImportPopupsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\ListPopupsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\SetDisplayConditionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\SetPopupStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups\UpdatePopupTool::class,

		// Statistics
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Statistics\ClearStatisticsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Statistics\GetStatisticsTool::class,

		// Options
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Options\GetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Options\SetOptionsTool::class,

		// Template library
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Templates\CreateFromTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Templates\ListTemplatesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Templates\RefreshTemplatesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Templates\SetTemplateFavoriteTool::class,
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
