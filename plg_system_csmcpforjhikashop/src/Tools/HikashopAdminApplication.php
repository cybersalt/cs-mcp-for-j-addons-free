<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/**
 * An AdministratorApplication for running HikaShop's own classes from inside
 * an API request. Not a tool; HikashopBootTrait::hkRun() builds it.
 *
 * HikaShop's classes are written for its administrator screens: they read the
 * current user from the application, send order mails with administrator
 * language strings, and build links that break under the API application
 * ("Error loading menu: api"). Running them with an administrator application
 * and the MCP token's account as its identity is what an administrator click
 * does.
 *
 * getTemplate(): inside an API request JPATH_THEMES is api/templates, which
 * does not exist, so the stock method throws "Could not find template". HikaShop
 * asks for it when it looks for mail and view overrides; the administrator
 * template's name is the answer an administrator click would give.
 */
final class HikashopAdminApplication extends AdministratorApplication
{
	private ?\stdClass $mcpTemplate = null;

	public function getTemplate($params = false)
	{
		if ($this->mcpTemplate === null) {
			$name = '';

			try {
				$db   = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
				$name = (string) $db->setQuery(
					"SELECT template FROM " . $db->quoteName('#__template_styles') . " WHERE client_id = 1 AND home = '1'",
					0,
					1
				)->loadResult();
			} catch (\Throwable $e) {
				$name = '';
			}

			$this->mcpTemplate = (object) [
				'template'    => preg_replace('/[^a-z0-9_\-]/i', '', $name) ?: 'atum',
				'params'      => new Registry(),
				'inheritable' => 0,
				'parent'      => '',
			];
		}

		return $params ? $this->mcpTemplate : $this->mcpTemplate->template;
	}
}
