<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\CwmsetupwizardHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\ProclaimAdminTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * Runs Proclaim's Setup Wizard with the answers given here, through
 * CwmsetupwizardModel::applyWizard(), after the same clean-up
 * CwmsetupwizardController::apply() gives the browser's answers (copied
 * field by field below). Proclaim's controller asks core.admin on Proclaim;
 * this needs a Super User, because the wizard writes outside Proclaim too.
 */
final class ApplySetupWizardTool extends AbstractTool
{
	use ProclaimBootTrait;
	use ProclaimAdminTrait;
	use AiSetupTrait;

	private const SECRETS = ['api_bible_api_key', 'youtube_api_key', 'vimeo_access_token'];

	public function getName(): string { return 'apply_proclaim_setup_wizard'; }

	public function getDescription(): string
	{
		return 'Run Proclaim\'s Setup Wizard with your answers, as finishing the wizard in the browser does. It sets Simple Mode '
			. 'from the ministry style (simple, full_media, multi_campus), saves the basic settings, creates the media servers '
			. 'for the chosen media type (only types not there yet), a default teacher and location when there are none, '
			. 'optional sample content and podcast, the scheduled tasks, front-end menu items (only if Proclaim has none), turns '
			. 'on campus filtering for multi_campus, and marks the wizard complete. dry_run: true shows the cleaned answers and '
			. 'what is already there; confirm: true applies. Super Users only (it also adds menu items and scheduled tasks). '
			. 'multi_campus: run apply_proclaim_location_wizard next. Logged in Joomla\'s '
			. 'action log.';
	}

	public function getInputSchema(): array
	{
		$s = static fn (string $d): array => ['type' => 'string', 'description' => $d];
		$b = static fn (string $d): array => ['type' => 'boolean', 'description' => $d];
		$i = static fn (string $d): array => ['type' => 'integer', 'description' => $d];

		return [
			'type'                 => 'object',
			'properties'           => [
				'ministry_style'        => ['type' => 'string', 'enum' => ['simple', 'full_media', 'multi_campus'], 'description' => 'Default simple.'],
				'org_name'              => $s('Organisation (church) name.'),
				'teacher_name'          => $s('Name for the default teacher.'),
				'default_bible_version' => $s('Bible version code, default kjv.'),
				'provider_getbible'     => $i('1 to use getBible (default 1).'),
				'provider_api_bible'    => $i('1 to use API.Bible (default 0).'),
				'api_bible_api_key'     => $s('API.Bible key (Super User).'),
				'uploadpath'            => $s('Upload folder, default /images/biblestudy/media/.'),
				'metadesc'              => $s('Site meta description for Proclaim pages.'),
				'primary_media'         => ['type' => 'string', 'enum' => ['local', 'youtube', 'vimeo', 'direct'], 'description' => 'Default local.'],
				'create_sample_content' => $b('Create a sample message.'),
				'use_default_images'    => $b('Use Proclaim\'s placeholder images.'),
				'enable_ai'             => $b('Save the AI Assist step below (provider, voice, key, faith tradition, other sources; Proclaim 10.7.16+ for the last three). Left-out AI fields keep their stored values.'),
				'enable_podcast'        => $b('Create a podcast and its feed task.'),
				'enable_backup'         => $b('Register the backup task.'),
				'enable_comments'       => $b('Comments on (the wizard records the choice).'),
				'social_sharing'        => $b('Social sharing on.'),
				'analytics_enabled'     => $i('1 (default) or 0.'),
				'studylistlimit'        => $i('Messages per page: 10, 20 (default), 30 or 50.'),
				'download_button_text'  => ['type' => 'string', 'enum' => ['Listen', 'Download', 'Watch']],
				'gdpr_mode'             => $i('1 to keep visitor data on the site (default 0).'),
				'podcast_title'         => $s('Podcast title.'),
				'podcast_description'   => $s('Podcast description.'),
				'podcast_author'        => $s('Podcast author.'),
				'podcast_email'         => $s('Podcast owner e-mail (published in the feed).'),
				'simple_mode_template'  => ['type' => 'string', 'enum' => ['simple_mode1', 'simple_mode2']],
				'simplegridtextoverlay' => $i('1 (default) or 0.'),
				'youtube_api_key'       => $s('YouTube API key (Super User).'),
				'youtube_channel_id'    => $s('YouTube channel id.'),
				'vimeo_access_token'    => $s('Vimeo access token (Super User).'),
				'location_address'      => $s('Default location address.'),
				'location_city'         => $s('City.'),
				'location_state'        => $s('State or province.'),
				'location_postcode'     => $s('Postcode.'),
				'location_phone'        => $s('Phone.'),
			] + $this->aiSchema() + [
				'dry_run'               => $b('Show the cleaned answers without applying.'),
				'confirm'               => $b('Required to apply.'),
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		// Proclaim asks only core.admin on Proclaim, but the wizard also adds Joomla menu items and scheduled
		// tasks and changes Administration settings, which these tools keep for Super Users.
		$this->pcRequireSuperUser($actor, 'Running the Setup Wizard (it adds menu items and scheduled tasks and changes Administration settings)');

		foreach (self::SECRETS as $key) {
			if (($arguments[$key] ?? null) === '[set, hidden]') {
				throw new \InvalidArgumentException($key . ' is "[set, hidden]", the placeholder get_proclaim_settings shows. Pass the real value, or leave it out. Nothing was changed.');
			}
		}

		$data      = $arguments;
		$sanitized = $this->sanitize($data);

		// Proclaim 10.7.16 saves the whole AI step (CwmsetupwizardModel::applyAiSettings()),
		// tradition and sources included, so left-out fields are sent as stored, not blank.
		if ($sanitized['enable_ai']) {
			$sanitized = array_merge($sanitized, $this->aiSanitize($arguments, $this->pcAdminParams(), $actor));
		}

		foreach (self::SECRETS as $key) {
			if ($sanitized[$key] !== '' && !$actor->authorise('core.admin')) {
				throw new \RuntimeException('Permission denied: passing ' . $key . ' (a credential) is for Super Users only. Leave it out, or ask a Super User. Nothing was changed.');
			}
		}

		$model = $this->pcModel('Cwmsetupwizard');
		$shown = $sanitized;

		foreach ([...self::SECRETS, 'ai_api_key'] as $key) {
			if (isset($shown[$key])) {
				$shown[$key] = $shown[$key] === '' ? '' : '[set, hidden]';
			}
		}

		if (!empty($arguments['dry_run'])) {
			$preset = CwmsetupwizardHelper::getPreset($sanitized['ministry_style']) ?? [];
			unset($preset['icon']);
			$preset['label']       = Text::_((string) ($preset['label'] ?? ''));
			$preset['description'] = trim(strip_tags(Text::_((string) ($preset['description'] ?? ''))));

			return ToolResult::json([
				'dry_run'             => true,
				'answers'             => $shown,
				'preset'              => $preset,
				'already_complete'    => CwmsetupwizardHelper::wizardComplete(),
				'current'             => $model->getCurrentState(),
				'next'                => 'Call again with confirm: true to apply.',
			]);
		}

		$this->pcRequireConfirm($arguments, 'Running the Setup Wizard changes settings and creates servers, records, tasks and menu items.');

		$summary = $model->applyWizard($sanitized);

		if (!CwmsetupwizardHelper::wizardComplete()) {
			throw new \RuntimeException('Proclaim ran the wizard but did not mark it complete. Check get_proclaim_setup_status.');
		}

		$this->pcAdminLog('Setup Wizard applied (' . $sanitized['ministry_style'] . ')', 'setup wizard', 'index.php?option=com_proclaim&view=cwmsetupwizard');

		return ToolResult::json([
			'ok'      => true,
			'summary' => $this->pcRedactSecrets($summary),
			'answers' => $shown,
			'next'    => $sanitized['ministry_style'] === 'multi_campus'
				? 'Map campuses to user groups with apply_proclaim_location_wizard (get_proclaim_setup_status shows the locations and groups).'
				: 'See the getting-started checklist with get_proclaim_setup_status.',
		]);
	}

	/** CwmsetupwizardController::apply()'s sanitising, unchanged. */
	private function sanitize(array $data): array
	{
		return [
			'ministry_style' => \in_array($data['ministry_style'] ?? '', ['simple', 'full_media', 'multi_campus'], true)
				? $data['ministry_style'] : 'simple',
			'org_name'              => trim((string) ($data['org_name'] ?? '')),
			'teacher_name'          => trim((string) ($data['teacher_name'] ?? '')),
			'default_bible_version' => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($data['default_bible_version'] ?? 'kjv')),
			'provider_getbible'     => (int) ($data['provider_getbible'] ?? 1),
			'provider_api_bible'    => (int) ($data['provider_api_bible'] ?? 0),
			'api_bible_api_key'     => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($data['api_bible_api_key'] ?? '')),
			'uploadpath'            => trim((string) ($data['uploadpath'] ?? '/images/biblestudy/media/')),
			'metadesc'              => trim((string) ($data['metadesc'] ?? '')),
			'primary_media'         => \in_array($data['primary_media'] ?? '', ['local', 'youtube', 'vimeo', 'direct'], true)
				? $data['primary_media'] : 'local',
			'create_sample_content' => !empty($data['create_sample_content']),
			'use_default_images'    => !empty($data['use_default_images']),
			'enable_ai'             => !empty($data['enable_ai']),
			'ai_provider'           => \in_array($data['ai_provider'] ?? '', ['claude', 'openai', 'gemini'], true)
				? $data['ai_provider'] : 'claude',
			'enable_podcast'        => !empty($data['enable_podcast']),
			'enable_backup'         => !empty($data['enable_backup']),
			'enable_comments'       => !empty($data['enable_comments']),
			'social_sharing'        => !empty($data['social_sharing']),
			'analytics_enabled'     => (int) ($data['analytics_enabled'] ?? 1),
			'studylistlimit'        => (int) ($data['studylistlimit'] ?? 20),
			'download_button_text'  => trim((string) ($data['download_button_text'] ?? 'Listen')),
			'gdpr_mode'             => (int) ($data['gdpr_mode'] ?? 0),
			'ai_voice'              => \in_array($data['ai_voice'] ?? '', ['third_person', 'first_person', 'conversational', 'summary'], true)
				? $data['ai_voice'] : 'third_person',
			'podcast_title'         => trim((string) ($data['podcast_title'] ?? '')),
			'podcast_description'   => trim((string) ($data['podcast_description'] ?? '')),
			'podcast_author'        => trim((string) ($data['podcast_author'] ?? '')),
			'podcast_email'         => filter_var(trim((string) ($data['podcast_email'] ?? '')), FILTER_SANITIZE_EMAIL),
			'simple_mode_template'  => \in_array($data['simple_mode_template'] ?? '', ['simple_mode1', 'simple_mode2'], true)
				? $data['simple_mode_template'] : 'simple_mode1',
			'simplegridtextoverlay' => (int) ($data['simplegridtextoverlay'] ?? 1),
			'youtube_api_key'       => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($data['youtube_api_key'] ?? '')),
			'youtube_channel_id'    => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($data['youtube_channel_id'] ?? '')),
			'vimeo_access_token'    => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($data['vimeo_access_token'] ?? '')),
			'location_address'      => trim((string) ($data['location_address'] ?? '')),
			'location_city'         => trim((string) ($data['location_city'] ?? '')),
			'location_state'        => trim((string) ($data['location_state'] ?? '')),
			'location_postcode'     => trim((string) ($data['location_postcode'] ?? '')),
			'location_phone'        => trim((string) ($data['location_phone'] ?? '')),
		];
	}
}
