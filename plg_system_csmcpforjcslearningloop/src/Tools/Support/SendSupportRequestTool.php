<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Support;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Controller\SupportController;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\SupportHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\Version;

/**
 * The Support screen's form (SupportController::submit): the same checks, the
 * same subject line and the same site details, sent to the address in
 * Options → Support through the site's own mailer. It sends real email, so it
 * needs confirm: true; without it, it returns the message it would send.
 */
final class SendSupportRequestTool extends AbstractTool
{
	use CsLearningLoopBootTrait;

	/** SupportController::TYPES, written out: a vendor constant in the schema breaks tools/list on sites without CS Learning. */
	private const TYPES = ['bug', 'feature', 'question', 'idea', 'other'];

	public function getName(): string { return 'send_cslearningloop_support_request'; }

	public function getDescription(): string
	{
		return 'Send a message from CS Learning Loop\'s Support screen to its support address (Options → Support, '
			. 'support@cybersalt.com by default) through the site\'s mailer, with the site URL and versions added like the '
			. 'form does. type: bug, feature, question, idea or other; subject 3-200 characters; message 10-5000; reply_to '
			. 'defaults to your account email. Sends real email: without confirm: true it only shows what it would send. At most '
			. '5 sent per user per hour.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'type'     => ['type' => 'string', 'enum' => self::TYPES],
				'subject'  => ['type' => 'string'],
				'message'  => ['type' => 'string'],
				'reply_to' => ['type' => 'string', 'description' => 'Reply-to email. Default: your account email.'],
				'confirm'  => ['type' => 'boolean', 'description' => 'true sends it. Default false (preview only).'],
			],
			'required'             => ['type', 'subject', 'message'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'view');

		$type    = strtolower(trim((string) ($arguments['type'] ?? '')));
		$subject = trim((string) ($arguments['subject'] ?? ''));
		$message = trim((string) ($arguments['message'] ?? ''));
		$replyTo = trim((string) ($arguments['reply_to'] ?? $actor->email));

		if (!\in_array($type, self::TYPES, true)) {
			throw new \InvalidArgumentException('type must be one of ' . implode(', ', self::TYPES) . '.');
		}

		if (mb_strlen($subject) < 3 || mb_strlen($subject) > 200) {
			throw new \InvalidArgumentException('subject must be 3 to 200 characters.');
		}

		if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) {
			throw new \InvalidArgumentException('message must be 10 to 5000 characters.');
		}

		if (!filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
			throw new \InvalidArgumentException('reply_to is not an email address.');
		}

		$typeLabel = html_entity_decode(Text::_('COM_CSLEARNINGLOOP_SUPPORT_TYPE_' . strtoupper($type)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$mailSubj  = str_replace(["\r", "\n"], ' ', sprintf('[CS Learning Loop] %s: %s', $typeLabel, $subject));
		$body      = $message . "\n\n" . str_repeat('-', 60) . "\n\n" . $this->siteDetails($actor, $replyTo);
		$to        = SupportHelper::getEmail();

		if (!$this->cslBool($arguments, 'confirm', false)) {
			return ToolResult::json([
				'sent'    => false,
				'preview' => ['to' => $to, 'reply_to' => $replyTo, 'subject' => $mailSubj, 'body' => $body],
				'note'    => 'Nothing was sent. Call again with confirm: true to send it.',
			]);
		}

		// A person sends a handful; a loop would turn the site's mailer into a relay.
		if ($this->sendsThisHour($actor, false) >= self::MAX_PER_HOUR) {
			return ToolResult::error('You have sent ' . self::MAX_PER_HOUR . ' support requests in the last hour, the most this tool sends. '
				. 'Nothing was sent; try again later, or write to ' . $to . ' directly.');
		}

		try {
			$mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
			$mailer->addRecipient($to);
			$mailer->addReplyTo($replyTo, (string) $actor->name);
			$mailer->setSubject($mailSubj);
			$mailer->setBody($body);
			$mailer->isHtml(false);

			if ($mailer->Send() !== true) {
				throw new \RuntimeException('The mailer did not send the message.');
			}
		} catch (\Throwable $e) {
			return ToolResult::json([
				'sent'    => false,
				'error'   => 'The site could not send the email (' . $this->exceptionTextForClient($e, $actor) . '). Send it by hand to ' . $to . '.',
				'message' => ['to' => $to, 'subject' => $mailSubj, 'body' => $body],
			], true);
		}

		$this->sendsThisHour($actor, true);

		return ToolResult::json(['sent' => true, 'to' => $to, 'subject' => $mailSubj]);
	}

	/** Support requests per user per hour. */
	private const MAX_PER_HOUR = 5;

	/**
	 * How many requests this user sent in the last hour, kept in Joomla's cache
	 * folder (caching forced on for this group only); $add records one more.
	 */
	private function sendsThisHour(User $actor, bool $add): int
	{
		try {
			$cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
				'defaultgroup' => 'csmcpforjcslearningloop_support',
				'caching'      => true,
				'lifetime'     => 60,
				'cachebase'    => JPATH_ADMINISTRATOR . '/cache',
			]);
			$key  = 'sends_' . (int) $actor->id;
			$now  = time();
			$list = json_decode((string) $cache->get($key), true);
			$list = array_values(array_filter(\is_array($list) ? $list : [], static fn ($t): bool => \is_int($t) && $t > $now - 3600));

			if ($add) {
				$list[] = $now;
				$cache->store((string) json_encode($list), $key);
			}

			return \count($list);
		} catch (\Throwable $e) {
			// The limit is a brake, not a gate: without a cache, sending still works.
			return 0;
		}
	}

	/**
	 * SupportController::siteDetails(), with the site URL taken without the
	 * API application's /api path.
	 */
	private function siteDetails(User $actor, string $replyTo): string
	{
		$lines = [
			'Site'                   => (string) preg_replace('#/api/?$#', '', rtrim(Uri::root(), '/')),
			'CS Learning Loop' => SupportController::packageVersion(),
			'Joomla'                 => (new Version())->getShortVersion(),
			'PHP'                    => PHP_VERSION,
			'Submitted by'           => trim(($actor->name ?? '') . ' <' . ($actor->email ?? '') . '>') . ' (via MCP)',
			'Reply to'               => $replyTo,
		];

		$out = '';

		foreach ($lines as $label => $value) {
			$out .= str_pad($label . ':', 26) . $value . "\n";
		}

		return $out;
	}
}
