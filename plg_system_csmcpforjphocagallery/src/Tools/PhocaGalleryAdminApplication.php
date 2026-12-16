<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/**
 * An AdministratorApplication for running Phoca Gallery's own administrator
 * code from inside an API request. Not a tool; PhocaGalleryBootTrait::pgRun()
 * builds it.
 *
 * Phoca Gallery's models read the request through the application (the image
 * save reads "task", the category save "subtask", the upload check "folder")
 * and the user through Factory::getUser(). Running them under this
 * application gives them an empty request of our own and the MCP token's
 * account, so nothing from the MCP call is mistaken for a form post.
 *
 * getTemplate(): inside an API request JPATH_THEMES is api/templates, which
 * does not exist, so the stock method throws "Could not find template". The
 * administrator template's name is the answer an administrator click would give.
 */
final class PhocaGalleryAdminApplication extends AdministratorApplication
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

	/**
	 * Phoca Gallery redirects after some admin actions (a category delete that
	 * is refused, the add-from-folder screen). A redirect would end the MCP
	 * request with an HTML response, so it is turned into an exception the
	 * tool reports instead. The tools check first so this should not happen.
	 */
	public function redirect($url, $status = 303)
	{
		$messages = [];

		// CMSApplication::getMessageQueue(true) empties the queue as it reads it.
		foreach ((array) \call_user_func([$this, 'getMessageQueue'], true) as $m) {
			$messages[] = strip_tags((string) ($m['message'] ?? ''));
		}

		throw new \RuntimeException('Phoca Gallery tried to leave the page (redirect)' . ($messages ? ': ' . implode(' ', $messages) : '.'));
	}
}
