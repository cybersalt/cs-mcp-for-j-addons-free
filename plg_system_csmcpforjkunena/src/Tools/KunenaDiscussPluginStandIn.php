<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;

/**
 * The properties Kunena Discuss 6.0/6.1's helper (KunenaDiscussHelper) reads
 * from its plugin object; PlgContentKunenaDiscuss declares the same public
 * properties. Not a tool. Built without its constructor by
 * StartDiscussThreadTool, because the real plugin refuses to set itself up
 * outside an article page. Discuss 6.2+ gets its own plugin class instead.
 */
final class KunenaDiscussPluginStandIn extends CMSPlugin
{
	public $app = null;

	public $db = null;

	public $user = null;

	public $config = null;
}
