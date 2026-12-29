<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Code Snippets MCP add-on plugin. Registers a tool set for Code Snippets
 * (com_tassoscodesnippets) by Tassos Marinos, free and Pro edition. What only Pro has
 * is in plg_system_csmcpforjcodesnippetspro.
 *
 * Writes go through Code Snippets' own model and table (CodesnippetsSnippetsTrait).
 * What changes on the site is worked out in one place, CodesnippetsImpactTrait, which
 * also asks for a confirmation, and who may write which code is decided in
 * CodesnippetsTextTrait.
 */
final class Csmcpforjcodesnippetsfree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Orientation and diagnostics
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Info\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Info\GetInfoTool::class,

		// Snippets
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\BatchSnippetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\CreateSnippetTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\DeleteSnippetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\DuplicateSnippetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\ExportSnippetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\GetShortcodeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\GetSnippetTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\ImportSnippetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\ListSmartTagsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\ListSnippetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\ReorderSnippetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\SetDisplayConditionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\SetSnippetStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets\UpdateSnippetTool::class,

		// Error logs
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Logs\ClearErrorLogsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Logs\GetErrorLogTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Logs\ListErrorLogsTool::class,

		// Options and safe mode
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Options\GetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Options\SetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Options\SetSafeModeTool::class,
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
