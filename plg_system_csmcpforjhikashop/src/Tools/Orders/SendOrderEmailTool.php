<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Orders;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * The order screen's "Send an e-mail" box (controllers/order.php mail / savemail):
 * class.order loadMail() builds HikaShop's "order notification" e-mail for the
 * order, the admin may change it, class.mail sendMail() sends it.
 */
final class SendOrderEmailTool extends AbstractTool
{
	use HikashopBootTrait;
	use OrdersTrait;

	public function getName(): string { return 'send_hikashop_order_email'; }

	public function getDescription(): string
	{
		return 'E-mail a HikaShop order to its customer, as the order screen\'s "Send an e-mail" button: HikaShop\'s own "order notification" '
			. 'e-mail (order details, status, link), built in the order\'s language. Optionally change the subject, the body (HTML; Joomla\'s text '
			. 'filters for your account apply), the recipient (default the customer), cc and bcc. preview: true returns the e-mail without '
			. 'sending it. Sending cannot be undone.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'           => ['type' => 'integer', 'description' => 'The order_id (or give order_number).'],
				'order_number' => ['type' => 'string'],
				'subject'      => ['type' => 'string', 'description' => 'Replace the subject.'],
				'body'         => ['type' => 'string', 'description' => 'Replace the HTML body.'],
				'to'           => ['type' => 'string', 'description' => 'Recipient e-mail (default: the customer\'s).'],
				'cc'           => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Cc addresses (at most 5).'],
				'bcc'          => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Bcc addresses (at most 5).'],
				'preview'      => ['type' => 'boolean', 'description' => 'Only build and return the e-mail; send nothing.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'order', 'manage', function () use ($arguments, $actor): array {
			$id      = $this->hkOrderId($arguments);
			$element = (object) ['order_id' => $id];
			$this->hkClass('order')->loadMail($element);
			$mail = $element->mail ?? null;

			if (!\is_object($mail)) {
				return ['ok' => false, 'error' => 'HikaShop could not build the order e-mail (see hikashop_messages). Nothing was sent.'];
			}

			if (isset($arguments['subject'])) {
				$mail->subject = $this->hkPlainText((string) $arguments['subject']);
			}

			if (isset($arguments['body'])) {
				$mail->body = (string) $this->hkFilterText((string) $arguments['body']);
			}

			if (isset($arguments['to'])) {
				$to = trim((string) $arguments['to']);

				if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
					return ['ok' => false, 'error' => 'to is not an e-mail address. Nothing was sent.'];
				}

				unset($mail->dst_email);
				$mail->dst_email = $to;
			}

			foreach (['cc', 'bcc'] as $k) {
				if (!isset($arguments[$k])) {
					continue;
				}

				$list = array_values(array_filter(array_map(static fn ($e) => trim((string) $e), (array) $arguments[$k]), 'strlen'));

				if (\count($list) > 5) {
					return ['ok' => false, 'error' => $k . ': at most 5 addresses. Nothing was sent.'];
				}

				foreach ($list as $e) {
					if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
						return ['ok' => false, 'error' => $k . ': "' . $e . '" is not an e-mail address. Nothing was sent.'];
					}
				}

				$mail->{$k . '_email'} = implode(',', $list);
			}

			$out = [
				'order_id' => $id,
				'to'       => (string) ($mail->dst_email ?? ''),
				'cc'       => (string) ($mail->cc_email ?? ''),
				'bcc'      => (string) ($mail->bcc_email ?? ''),
				'subject'  => (string) ($mail->subject ?? ''),
			];

			if (!empty($arguments['preview'])) {
				return $out + ['ok' => true, 'sent' => false, 'body' => (string) ($mail->body ?? '')];
			}

			if ($out['to'] === '') {
				return ['ok' => false, 'error' => 'The order\'s customer has no e-mail address; give "to". Nothing was sent.'];
			}

			$mailClass = $this->hkClass('mail');
			$mailClass->sendMail($mail);

			// A record on the order of who was e-mailed, by whom (HikaShop's own box writes nothing).
			if ($mailClass->mail_success) {
				$row   = $this->hkOrderRow($id);
				$entry = (object) [
					'order_id'     => $id,
					'order_status' => $row['order_status'] ?? '',
					'old'          => (object) ($row ?? []),
					'history'      => (object) [
						'history_reason'   => 'E-mail "' . mb_substr($out['subject'], 0, 120) . '" sent to ' . implode(', ', array_filter([$out['to'], $out['cc'], $out['bcc']])) . ' by MCP for HikaShop (' . $actor->username . ')',
						'history_notified' => 1,
						'history_type'     => 'email sent',
					],
				];
				$this->hkClass('history')->addRecord($entry);
			}

			return $out + ['ok' => (bool) $mailClass->mail_success, 'sent' => (bool) $mailClass->mail_success]
				+ ($mailClass->mail_success ? [] : ['error' => 'HikaShop could not send the e-mail (the e-mail is unpublished in HikaShop → System → Emails, or the mailer failed; see hikashop_messages).']);
		});
	}
}
