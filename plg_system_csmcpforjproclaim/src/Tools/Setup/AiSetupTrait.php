<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * The AI Assist step of Proclaim's Setup Wizard (Proclaim 10.7.16):
 * CwmsetupwizardController::sanitizeAi() for the provider, voice, API key,
 * faith tradition and other sources. A field left out keeps the stored value
 * (Proclaim's step shows the current values, so a browser always sends them).
 */
trait AiSetupTrait
{
	/** Input-schema entries for the AI step. */
	protected function aiSchema(): array
	{
		return [
			'ai_provider'  => ['type' => 'string', 'enum' => ['claude', 'openai', 'gemini'], 'description' => 'AI provider. Default: the stored one.'],
			'ai_voice'     => ['type' => 'string', 'enum' => ['third_person', 'first_person', 'conversational', 'summary'], 'description' => 'Writing voice. Default: the stored one.'],
			'ai_api_key'   => ['type' => 'string', 'description' => 'The provider\'s API key (letters, digits, - and _, 20-256 characters). Super User. Left out or empty: the stored key is kept.'],
			'ai_tradition' => ['type' => 'string', 'description' => 'The church\'s faith tradition, plain text, up to 100 characters (get_proclaim_setup_status lists the suggested ones). Default: the stored one; "" clears it.'],
			'ai_sources'   => ['type' => 'string', 'description' => 'Other sources AI Assist may cite by name, plain text, up to 500 characters. Default: the stored ones; "" clears them.'],
		];
	}

	/**
	 * The AI step's fields, cleaned as Proclaim cleans them, with left-out fields
	 * taken from the stored settings. Refuses a malformed key, the "[set, hidden]"
	 * placeholder, and a key from anyone but a Super User.
	 *
	 * @return  array{ai_provider: string, ai_voice: string, ai_api_key: string, ai_tradition: string, ai_sources: string}
	 */
	protected function aiSanitize(array $arguments, Registry $stored, User $actor): array
	{
		$key = trim((string) ($arguments['ai_api_key'] ?? ''));

		if ($key === '[set, hidden]') {
			throw new \InvalidArgumentException('ai_api_key is "[set, hidden]", the placeholder get_proclaim_settings shows. Leave it out to keep the stored key. Nothing was changed.');
		}

		if ($key !== '' && !preg_match('/^[A-Za-z0-9_-]{20,256}$/', $key)) {
			throw new \InvalidArgumentException('ai_api_key doesn\'t look like a provider API key (letters, digits, - and _ only, 20-256 characters), so Proclaim would refuse it. Nothing was changed.');
		}

		if ($key !== '' && !$actor->authorise('core.admin')) {
			throw new \RuntimeException('Permission denied: setting the AI API key (a credential) is for Super Users only. Leave it out, or ask a Super User. Nothing was changed.');
		}

		$data = [
			'ai_provider'  => (string) ($arguments['ai_provider'] ?? $stored->get('ai_provider', 'claude')),
			'ai_voice'     => (string) ($arguments['ai_voice'] ?? $stored->get('ai_voice', 'third_person')),
			'ai_api_key'   => $key,
			'ai_tradition' => (string) ($arguments['ai_tradition'] ?? $stored->get('ai_tradition', '')),
			'ai_sources'   => (string) ($arguments['ai_sources'] ?? $stored->get('ai_sources', '')),
		];

		// Refuse values outside the lists rather than let them fall back silently.
		foreach (['ai_provider', 'ai_voice'] as $field) {
			$allowed = $this->aiSchema()[$field]['enum'];

			if (\in_array($data[$field], $allowed, true)) {
				continue;
			}

			if (\array_key_exists($field, $arguments)) {
				throw new \InvalidArgumentException($field . ' must be one of ' . implode(', ', $allowed) . '. Nothing was changed.');
			}

			// A stored value outside the list: Proclaim's own default, as sanitizeAi() does.
			$data[$field] = $allowed[0];
		}

		$controller = \CWM\Component\Proclaim\Administrator\Controller\CwmsetupwizardController::class;

		if (method_exists($controller, 'sanitizeAi')) {
			$clean = $controller::sanitizeAi($data);
			unset($clean['ai_key_invalid']);

			return $clean;
		}

		// Before Proclaim 10.7.16 (no sanitizeAi()): the same cleaning, done here.
		$data['ai_tradition'] = mb_substr(trim(strip_tags($data['ai_tradition'])), 0, 100);
		$data['ai_sources']   = mb_substr(trim(strip_tags($data['ai_sources'])), 0, 500);

		return $data;
	}

	/** What the AI step would save, the key never shown. */
	protected function aiShown(array $ai, Registry $stored): array
	{
		return [
			'ai_provider'  => $ai['ai_provider'],
			'ai_voice'     => $ai['ai_voice'],
			'ai_api_key'   => $ai['ai_api_key'] !== '' ? '[new key, hidden]' : (trim((string) $stored->get('ai_api_key', '')) !== '' ? '[stored key kept]' : ''),
			'ai_tradition' => $ai['ai_tradition'],
			'ai_sources'   => $ai['ai_sources'],
		];
	}
}
