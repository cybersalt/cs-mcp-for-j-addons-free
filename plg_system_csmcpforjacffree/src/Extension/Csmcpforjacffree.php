<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Advanced Custom Fields MCP add-on plugin. Registers a tool set for the field types
 * that Advanced Custom Fields by Tassos Marinos adds to Joomla's custom fields, free
 * and Pro edition. What only Pro has is in plg_system_csmcpforjacfpro.
 *
 * Options of a type come from the vendor's own forms (AcfTypesTrait), fields and
 * values are saved with Joomla's own field model (AcfFieldFlowTrait, AcfValueFlowTrait),
 * how a value is stored is in AcfFormatsTrait, and who may write which text is decided
 * in AcfTextTrait.
 */
final class Csmcpforjacffree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Orientation and diagnostics
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Info\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Info\GetInfoTool::class,

		// Field types
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Types\ListFieldTypesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Types\SetFieldTypeStateTool::class,

		// Fields
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Fields\CreateFieldTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Fields\GetFieldTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Fields\ListFieldsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Fields\UpdateFieldTool::class,

		// Values
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values\GetValuesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values\ListValueChoicesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values\PreviewFieldTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values\SetSubformValueTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values\SetValueTool::class,

		// Options
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Options\GetOptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Options\SetOptionsTool::class,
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
