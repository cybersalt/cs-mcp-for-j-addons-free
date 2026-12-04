<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/**
 * An AdministratorApplication for running Kunena's own classes from inside an
 * API request. Not a tool; KunenaBootTrait::kuRun() builds it.
 *
 * Why an administrator application at all: Kunena's router (KunenaRoute)
 * initialises itself the moment its file is loaded, and outside the site and
 * administrator clients it asks the application for the site menu, which the
 * API application cannot give. In the administrator client KunenaRoute takes
 * its "admin" branch and builds plain URLs, exactly as when an administrator
 * works in Kunena's back end. Kunena also reads the current user from the
 * application (KunenaUserHelper::initialize()), so the MCP token's account is
 * loaded as this application's identity.
 *
 * The one difference from the stock class is getTemplate(): inside an API
 * request JPATH_THEMES is api/templates, which does not exist, so the stock
 * method throws "Could not find template". Kunena asks for it when it looks
 * for template overrides; the administrator template's name is the answer an
 * administrator click would give.
 */
final class KunenaAdminApplication extends AdministratorApplication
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
