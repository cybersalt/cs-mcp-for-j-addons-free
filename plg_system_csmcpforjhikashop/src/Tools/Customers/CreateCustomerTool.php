<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Customers;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Make a HikaShop customer record for a Joomla user or a guest e-mail (class.user save()). */
final class CreateCustomerTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'create_hikashop_customer'; }

	public function getDescription(): string
	{
		return 'Create the HikaShop customer record for an existing Joomla user (joomla_id) or for a guest (email only), through HikaShop\'s own '
			. 'save, e.g. before create_hikashop_order for a phone order. HikaShop normally makes these itself when someone registers or checks out. '
			. 'Refused if that user or e-mail already has one (the existing user_id is returned). No Joomla account is created and nobody is mailed.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'joomla_id' => ['type' => 'integer'],
				'email'     => ['type' => 'string', 'description' => 'For a guest customer (no Joomla account).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'user', 'manage', function () use ($arguments): array {
			$db  = $this->db;
			$obj = new \stdClass();

			if (!empty($arguments['joomla_id'])) {
				$ju = $db->setQuery('SELECT id, email FROM #__users WHERE id = ' . (int) $arguments['joomla_id'])->loadAssoc();

				if (!$ju) {
					return ['ok' => false, 'error' => 'No Joomla user ' . (int) $arguments['joomla_id'] . '. Nothing was created.'];
				}

				$have = (int) $db->setQuery('SELECT user_id FROM #__hikashop_user WHERE user_cms_id = ' . (int) $ju['id'])->loadResult();

				if ($have) {
					return ['ok' => false, 'error' => 'That Joomla user is already HikaShop customer ' . $have . '.', 'user_id' => $have];
				}

				$obj->user_cms_id = (int) $ju['id'];
				$obj->user_email  = $ju['email'];
			} elseif (!empty($arguments['email'])) {
				$email = trim($this->hkPlainText((string) $arguments['email']));

				if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
					return ['ok' => false, 'error' => 'email is not a valid e-mail address. Nothing was created.'];
				}

				$have = (int) $db->setQuery('SELECT user_id FROM #__hikashop_user WHERE user_email = ' . $db->quote($email))->loadResult();

				if ($have) {
					return ['ok' => false, 'error' => 'That e-mail is already HikaShop customer ' . $have . '.', 'user_id' => $have];
				}

				$obj->user_cms_id = 0;
				$obj->user_email  = $email;
			} else {
				return ['ok' => false, 'error' => 'Give joomla_id or email.'];
			}

			$id = (int) $this->hkClass('user')->save($obj);

			if ($id <= 0) {
				return ['ok' => false, 'error' => 'HikaShop refused to create the customer. See hikashop_messages.'];
			}

			return ['ok' => true, 'created' => true, 'customer' => $db->setQuery('SELECT user_id, user_cms_id, user_email, user_created FROM #__hikashop_user WHERE user_id = ' . $id)->loadAssoc()];
		});
	}
}
