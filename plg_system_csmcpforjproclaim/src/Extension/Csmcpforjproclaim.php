<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolRegistry;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Proclaim MCP add-on. Built against Proclaim 10.7.9 (CWM Team / Christian Web
 * Ministries, 2026-11-25) and MCP for J 2.15.0.
 *
 * WHY THIS ADD-ON IS FREE. Proclaim is free (GPL), so MCP access to it is free
 * too. It was planned with Proclaim's maintainer in Proclaim discussion #2420.
 *
 * ---------------------------------------------------------------------------
 * PROCLAIM'S RULES, IN-PROCESS
 * ---------------------------------------------------------------------------
 *
 *   An MCP request is a Joomla API request to MCP for J, not to Proclaim, so
 *   Proclaim's own REST controllers and Joomla's core.api check on Proclaim
 *   never run for it. Every tool therefore reuses Proclaim's classes directly:
 *   its admin models (campus/access filtering, ordering whitelist, their own
 *   canDelete()/canEditState()), its REST views' field lists, its REST write
 *   rules (stripProtectedFields: unpublished + pending_review without Edit
 *   State) and its action-log keys. Every check is in ProclaimBootTrait, with
 *   the Proclaim class it copies.
 *
 *   Who may read is the site owner's choice (Proclaim's open decision 2):
 *   Access Administration Interface on Proclaim (default), Access Web Services
 *   on Proclaim, or both. See the plugin's options.
 *
 * Every tool name contains "proclaim" and every tool is in the category
 * "proclaim", so ?categories=proclaim gives an AI app just these tools.
 */
final class Csmcpforjproclaim extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Diagnostics.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Diagnostics\ListFieldsTool::class,

		// Messages.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\ListMessagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\GetMessageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\CreateMessageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\UpdateMessageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\SetMessageStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\DeleteMessageTool::class,

		// MediaFiles.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\ListMediaFilesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\GetMediaFileTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\CreateMediaFileTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\UpdateMediaFileTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\SetMediaFileStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\DeleteMediaFileTool::class,

		// Teachers.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers\ListTeachersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers\GetTeacherTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers\CreateTeacherTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers\UpdateTeacherTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers\SetTeacherStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers\DeleteTeacherTool::class,

		// Series.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series\ListSeriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series\GetSeriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series\CreateSeriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series\UpdateSeriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series\SetSeriesStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series\DeleteSeriesTool::class,

		// Topics.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Topics\ListTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Topics\GetTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Topics\CreateTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Topics\UpdateTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Topics\SetTopicStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Topics\DeleteTopicTool::class,

		// Locations.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations\ListLocationsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations\GetLocationTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations\CreateLocationTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations\UpdateLocationTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations\SetLocationStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations\DeleteLocationTool::class,

		// MessageTypes.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MessageTypes\ListMessageTypesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MessageTypes\GetMessageTypeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MessageTypes\CreateMessageTypeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MessageTypes\UpdateMessageTypeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MessageTypes\SetMessageTypeStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MessageTypes\DeleteMessageTypeTool::class,

		// Servers.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\ListServersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\GetServerTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\CreateServerTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\UpdateServerTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\SetServerStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\DeleteServerTool::class,

		// Podcasts.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\ListPodcastsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\GetPodcastTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\CreatePodcastTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\UpdatePodcastTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\SetPodcastStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\DeletePodcastTool::class,

		// Templates.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\ListTemplatesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\GetTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\CreateTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\UpdateTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\SetTemplateStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\DeleteTemplateTool::class,

		// TemplateCodes.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes\ListTemplateCodesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes\GetTemplateCodeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes\CreateTemplateCodeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes\UpdateTemplateCodeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes\SetTemplateCodeStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes\DeleteTemplateCodeTool::class,

		// Comments.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments\ListCommentsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments\GetCommentTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments\CreateCommentTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments\UpdateCommentTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments\SetCommentStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Comments\DeleteCommentTool::class,

		// Playlists.
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\ListPlaylistsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\GetPlaylistTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\CreatePlaylistTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\UpdatePlaylistTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\SetPlaylistStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\DeletePlaylistTool::class,

		// == A: messages + media files extras ==
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\SearchMessagesByScriptureTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\CopyMessageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\BatchUpdateMessagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\ResetMessageHitsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\SuggestMessageTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\GenerateMessageAiTextTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\SyncMessageFromYoutubeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\FillMediaFileDurationsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages\ListPendingReviewTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\BatchUpdateMediaFilesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\SetMediaFileProtectionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\ResetMediaFileCountsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\SetMediaFileChaptersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\GetMediaFileCaptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\SetMediaFileCaptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\GenerateMediaFileCaptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles\PushVideoDescriptionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CheckInRecordsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\SetOrderingTool::class,

		// == B: servers, podcasts, playlists, YouTube extras ==
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\ListServerTypesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\TestServerConnectionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\QueryServerPlatformTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\SyncPlatformStatsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers\MigrateLegacyServersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\GeneratePodcastFeedsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\ValidatePodcastFeedTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\RepairPodcastEpisodesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\SubmitPodcastToIndexTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Podcasts\GetEpisodeAuditTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Series\RenumberSeriesEpisodesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\ImportPlaylistTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Playlists\PushPlaylistTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube\GetYoutubeLogTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube\ResetYoutubeQuotaTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube\ClearYoutubeLogTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube\DisconnectYoutubeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Youtube\DownloadYoutubeCaptionTool::class,

		// == C: status, settings, health, permissions, templates, comments, analytics ==
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\GetInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\SetHealthCheckQuietTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\DismissSimpleModeNoticeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Status\QueryTableTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings\GetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings\UpdateSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings\ListAiModelsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings\GetPermissionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Settings\SetPermissionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\GetSetupStatusTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\AcceptLicenseTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\ApplySetupWizardTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\DismissSetupWizardTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\ApplyAiSetupTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\DismissAiSetupPromptTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\DismissSetupChecklistTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\ApplyLocationWizardTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Setup\DismissLocationWizardTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\CopyTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\ExportTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\ImportTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Analytics\GetAnalyticsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Analytics\GetPlayerStatsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Analytics\SeedAnalyticsFromLegacyTool::class,

		// == D: maintenance ==
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\ResetStatsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\SetMediaPlayersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\ArchiveMessagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\UpdateAliasesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\SyncSchemaTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\CheckAssetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\FixAssetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup\CreateBackupTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup\ListBackupsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Backup\RestoreBackupTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\GetCsvTemplateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\ImportMessagesCsvTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Images\GetImageStatusTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Images\RunImageTaskTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations\MergeLocationsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers\ResetTeacherOrderingTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\GetUpgradeStatusTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\RunUpgradeStepTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\RunMigrationTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\RunTaskTool::class,
		\Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Maintenance\RunPostInstallTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		/*
		 * Runs on EVERY request. RegisterToolsEvent lives in com_csmcpforj; a bare
		 * ::EVENT_NAME access would autoload it and fatal the whole site (front end
		 * and administrator) when MCP for Joomla is not installed. class_exists()
		 * returns false instead. Do not "simplify" this.
		 */
		if (!class_exists(RegisterToolsEvent::class)) {
			return [];
		}

		return [RegisterToolsEvent::EVENT_NAME => 'onRegisterTools'];
	}

	public function onRegisterTools(RegisterToolsEvent $event): void
	{
		// MCP for J 2.15.0 is the minimum (ADDON-DEVELOPMENT.md, "Minimum version"):
		// older versions guess read-only from the name and let a later tool replace ours.
		if (!method_exists(ToolRegistry::class, 'collect')) {
			return;
		}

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
