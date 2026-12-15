<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * MCP add-on for Cybersalt's own VMT (VirtueMartTemplates.net) and ET
 * (EnergizeThemes.com) Joomla templates.
 *
 * v1.0.0 shipped 13 tools across 5 categories; v1.1.0 adds the template
 * settings export / import pair (15 tools).
 *
 * ---------------------------------------------------------------------------
 * WHY THIS ONE IS FREE, AND WHAT IT DOES NOT HAVE TO GATE
 * ---------------------------------------------------------------------------
 *
 * This add-on wraps our OWN commercial products, and it is free: the add-on is
 * only useful on a site running a VMT or ET template, and buying the template
 * is what pays for it. There is no membership gate and no catalog gate; the
 * package is a public download.
 *
 * That is a different situation from the Page Builder CK Pro add-on, which sits
 * on top of somebody else's extension and therefore has to honour that vendor's
 * Pro gate at runtime — a weak paywall is not permission to walk through it.
 * There is no third-party gate here to honour, so there is no runtime licence
 * check of any kind.
 *
 * What every tool DOES do is refuse cleanly, with a message that says why, on
 * a site where no VMT or ET template is installed. It also refuses any
 * template folder that is not one of ours. That second refusal is not
 * commercial — it is what keeps a tool that reads and writes `.php` from being
 * a general filesystem capability.
 *
 * ---------------------------------------------------------------------------
 * THE HONEST PART: TWO OF THESE TOOLS EXIST BECAUSE OF A GAP IN OUR OWN CORE
 * ---------------------------------------------------------------------------
 *
 * cs-mcp-for-j core cannot see these templates at all. Its
 * `TemplateFilePathTrait::templateJailRoot()` hardcodes the jail to
 * `JPATH_ROOT/media/templates/<client>/<template>/`
 * (TemplateFilePathTrait.php:161-165), the Joomla 4+ media layout. VMT and ET
 * templates install to the legacy `templates/<element>/` path and their
 * manifests declare no `<media>` element, so that directory never exists and
 * `resolveTemplatePath()` throws "Template not installed at this path" —
 * for `list_template_files` and `read_template_file` just as much as for
 * `write_template_file`. Separately, `.php` is on core's write denylist
 * (TemplateFilePathTrait.php:151-158), and every VirtueMart override in a VMT
 * template is `.php`.
 *
 * So `list_vmtet_template_files`, `read_vmtet_template_file` and
 * `write_vmtet_template_file` reimplement path handling that ideally would not
 * need reimplementing. **The right long-term fix is to teach core's path
 * resolver about the legacy path**, at which point three of the thirteen tools
 * here become redundant and should be retired. We are not going to pretend
 * otherwise: the durable value of this add-on is the override drift detection,
 * not the path workaround. Core's `.php` write denylist is deliberate and
 * well-reasoned and is NOT weakened here — this add-on adds a separate,
 * narrower opt-in that is per-call and scoped to our own templates.
 *
 * ---------------------------------------------------------------------------
 * WHAT THE ADD-ON IS ACTUALLY FOR
 * ---------------------------------------------------------------------------
 *
 * A VMT template ships frozen copies of VirtueMart core view files under
 * `templates/<element>/html/com_virtuemart/`. VirtueMart keeps editing the
 * originals; the copies do not change. The shop then silently misses whatever
 * upstream added — no error, no log — or fatals when a helper an override
 * calls is renamed. Across roughly 69 VMT templates at about 15 overrides each
 * that is on the order of a thousand frozen copies. Nothing in Joomla, in
 * VirtueMart or in cs-mcp-for-j core will tell you which of them have rotted.
 * `check_vmtet_override_drift` does, and `diff_vmtet_override` shows you
 * exactly which upstream lines an override is missing.
 *
 * ---------------------------------------------------------------------------
 * DESIGN RULES EVERY TOOL HERE FOLLOWS
 * ---------------------------------------------------------------------------
 *
 *   - Key on the element (folder) name, never on the manifest `<name>`. Live
 *     Avant ships `<name>Avant</name>` from the folder `avant`; ET/Captiva
 *     ships `<name>captivashop</name>`.
 *   - Never branch on brand. Probe for `html/com_virtuemart/`. ET/Captiva and
 *     a dozen more ET shop templates are VirtueMart templates despite the
 *     branding; brand-based branching mis-handles every one of them.
 *   - Validate params against the INSTALLED template's own `<config>`. There
 *     is a durable house schema, but field counts range 139 to 375, so a
 *     hardcoded list would reject valid keys on half the fleet.
 *   - Read-modify-write the whole params blob. Never partial-write JSON.
 *   - Coerce params to strings. The blob holds strings and the templates
 *     compare with `==` against '1'.
 *
 * See VmtetBootTrait for the path jail and the detection logic, and
 * OverrideMapTrait for how an override is mapped back to the core file it
 * shadows and how confident that mapping is.
 */
final class Csmcpforjvmtettemplates extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Inventory — the entry point. Everything else takes the element this
		// returns.
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Templates\ListTemplatesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Templates\GetChangelogTool::class,

		// Config — schema, annotated style params, and a validated setter.
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config\GetTemplateSchemaTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config\GetTemplateStyleTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config\SetTemplateParamsTool::class,

		// Settings files — the template's own Export / Import Settings tab,
		// same file and same rules (SettingsTransferTrait).
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config\ExportTemplateSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Config\ImportTemplateSettingsTool::class,

		// Overrides — the reason the add-on exists.
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Overrides\ListOverridesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Overrides\CheckOverrideDriftTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Overrides\DiffOverrideTool::class,

		// Files at the legacy path, which core cannot reach.
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Files\ListTemplateFilesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Files\ReadTemplateFileTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Files\WriteTemplateFileTool::class,

		// Diagnostics.
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Diagnostics\GetComponentInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Diagnostics\CheckHealthTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		/*
		 * This runs on EVERY request, for every enabled system plugin, before
		 * anything has a chance to check whether MCP for Joomla is present.
		 *
		 * RegisterToolsEvent lives in com_csmcpforj. Reading ::EVENT_NAME off it
		 * is a class-constant access, which triggers the autoloader — and if the
		 * component is not installed, PHP raises
		 * `Error: Class "...RegisterToolsEvent" not found`. That is a fatal on
		 * every page load, front end AND administrator, which locks the operator
		 * out of the very screen they would use to disable this plugin. Recovery
		 * means FTP or direct database access.
		 *
		 * class_exists() returns false instead of throwing, so without the core
		 * component this plugin subscribes to nothing and the site is untouched.
		 * Do not "simplify" this back to a bare constant access.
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
