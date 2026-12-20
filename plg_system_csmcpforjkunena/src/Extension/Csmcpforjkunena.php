<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Kunena MCP add-on. Built against Kunena 7.1.1 (2026-11-10) and Kunena
 * Discuss 6.0.5, on Joomla 5.4 and 6.
 *
 * WHY THIS ADD-ON IS FREE. Kunena is free (GPL), so MCP access to it is free.
 *
 * ---------------------------------------------------------------------------
 * KUNENA FEATURE → TOOL
 * ---------------------------------------------------------------------------
 *
 *   Health, versions, mail settings, counters   check_kunena_health
 *   Recount Statistics (that works, checked)    recount_kunena_statistics
 *   Any Kunena table, read-only                 query_kunena_table
 *   Configuration screen                        get_kunena_config, set_kunena_config
 *   Categories and sections                     list_ / get_ / create_ / update_ / delete_kunena_category(ies),
 *     (order, aliases, moderators,              reorder_kunena_categories
 *     access, access_post / access_reply)
 *   Topics: read                                list_kunena_topics, get_kunena_topic
 *   Topics: new topic, reply (as the token's    create_kunena_topic, create_kunena_reply
 *     account; poll, private part, subscribe,
 *     back-dating; no mail unless notify)
 *   Topics: move, merge, split, shadow          move_kunena_topic
 *   Topics: sticky, lock, trash, restore,       set_kunena_topic_state
 *     approve
 *   Topics: delete permanently                  delete_kunena_topics
 *   Topic rating                                rate_kunena_topic
 *   Posts: read, moderation queue, trash        list_kunena_messages, get_kunena_message
 *   Posts: edit                                 update_kunena_message
 *   Posts: approve, trash, restore              set_kunena_message_state
 *   Posts: delete permanently                   delete_kunena_messages
 *   Thank you                                   set_kunena_thankyou
 *   Polls                                       set_kunena_poll, delete_kunena_poll, vote_kunena_poll,
 *                                               reset_kunena_poll_votes
 *   Attachments                                 list_ / upload_ / delete_kunena_attachment(s)
 *   Announcements                               list_kunena_announcements, set_kunena_announcement,
 *                                               delete_kunena_announcement
 *   Users, profiles                             list_kunena_users, get_kunena_user, update_kunena_user
 *   Moderator rights                            set_kunena_user_moderator
 *   Bans and blocks                             set_kunena_user_ban, list_kunena_bans
 *   Karma                                       set_kunena_karma
 *   All posts of a user: trash / move           moderate_kunena_user_messages
 *   Ranks                                       list_kunena_ranks, set_kunena_rank, delete_kunena_rank
 *   Smilies                                     list_kunena_smilies, set_kunena_smiley, delete_kunena_smiley
 *   Subscriptions and favourites                list_kunena_subscriptions, set_kunena_subscription
 *   Private messages (Kunena 7: private parts   list_kunena_private_messages; written with private_text
 *     of posts)                                 on create_kunena_topic / create_kunena_reply
 *   Notification mail queue                     list_kunena_mail_queue, delete_kunena_mail_queue
 *   Activity / moderation log                   list_kunena_logs, delete_kunena_logs
 *   Tools: Prune, Synchronise Users,            prune_kunena_topics, sync_kunena_users, cleanup_kunena_ips
 *     Clean up IPs
 *   Kunena Discuss (article ↔ topic)            start_kunena_discuss_thread (runs the plugin's own
 *                                               createTopic()), list_kunena_discuss_links,
 *                                               set_kunena_discuss_link
 *   CS Kunena SEO plugin (our free plugin;     get_kunena_seo_status, get_kunena_seo_settings,
 *     tools refuse when it isn't installed):   set_kunena_seo_settings, check_kunena_seo_page,
 *     status, settings, what a guest gets      check_kunena_seo_topics; on/off = core
 *     on a topic / area / index page           set_extension_enabled
 *
 * ---------------------------------------------------------------------------
 * WHAT WE DELIBERATELY DO NOT BUILD
 * ---------------------------------------------------------------------------
 *
 *   - Kunena's Tools → Synchronise Users "delete banned users": its query
 *     deletes every BLOCKED Joomla account on the site, not only forum bans.
 *   - Reporting a member to stopforumspam.com (Kunena's ban form does it on
 *     every new ban): it sends their name, email and IP to an outside service.
 *   - Templates, template params, plugins, menu fix, sample data, install /
 *     uninstall: site-building screens core MCP for J already covers
 *     (template and plugin tools) or that change Kunena's own files.
 *   - Changing a poll vote: Kunena 7.1.1 writes it with invalid SQL after
 *     moving the counts (see VotePollTool).
 */
final class Csmcpforjkunena extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Diagnostics and configuration.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Diagnostics\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Diagnostics\RecountStatisticsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Diagnostics\QueryTableTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Config\GetConfigTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Config\SetConfigTool::class,

		// Categories.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories\ListCategoriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories\GetCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories\CreateCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories\UpdateCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories\DeleteCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Categories\ReorderCategoriesTool::class,

		// Topics.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\ListTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\GetTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\CreateTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\CreateReplyTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\MoveTopicTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\SetTopicStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\DeleteTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Topics\RateTopicTool::class,

		// Posts.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages\ListMessagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages\GetMessageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages\UpdateMessageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages\SetMessageStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages\DeleteMessagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Messages\SetThankyouTool::class,

		// Polls.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Polls\SetPollTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Polls\DeletePollTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Polls\VotePollTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Polls\ResetPollVotesTool::class,

		// Attachments.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Attachments\ListAttachmentsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Attachments\UploadAttachmentTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Attachments\DeleteAttachmentsTool::class,

		// Announcements.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Announcements\ListAnnouncementsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Announcements\SetAnnouncementTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Announcements\DeleteAnnouncementTool::class,

		// Users.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\ListUsersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\GetUserTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\UpdateUserTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\SetUserModeratorTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\SetUserBanTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\ListBansTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\SetKarmaTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users\ModerateUserMessagesTool::class,

		// Ranks and smilies.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Ranks\ListRanksTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Ranks\SetRankTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Ranks\DeleteRankTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Smilies\ListSmiliesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Smilies\SetSmileyTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Smilies\DeleteSmileyTool::class,

		// Subscriptions and private parts.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Subscriptions\ListSubscriptionsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Subscriptions\SetSubscriptionTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\PrivateMessages\ListPrivateMessagesTool::class,

		// Mail queue and logs.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Mail\ListMailQueueTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Mail\DeleteMailQueueTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Logs\ListLogsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Logs\DeleteLogsTool::class,

		// Maintenance.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Maintenance\PruneTopicsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Maintenance\SyncUsersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Maintenance\CleanupIpsTool::class,

		// Kunena Discuss.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Discuss\StartDiscussThreadTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Discuss\ListDiscussLinksTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Discuss\SetDiscussLinkTool::class,

		// CS Kunena SEO (plg_system_cskunenaseo), when installed.
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo\GetStatusTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo\GetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo\SetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo\CheckPageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo\CheckTopicsTool::class,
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
