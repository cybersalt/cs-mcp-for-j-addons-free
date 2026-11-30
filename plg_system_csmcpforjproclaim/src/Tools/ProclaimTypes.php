<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools;

\defined('_JEXEC') or die;

/**
 * Proclaim's record types, as its own code names them.
 *
 *   section    the access.xml section (com_proclaim.<section>)
 *   table      the #__bsms_* table
 *   model      the admin item model (Cwm<model>Model), list = the list model
 *   alias      the table alias the list model's query uses
 *   title      the title column (action log, refusals)
 *   label      what a person calls one
 *   log        the action-log type (COM_PROCLAIM_ACTION_LOG_TYPE_*)
 *   ordering   the list model's default ordering
 *   list/item  the fields returned: the REST views' fieldsToRenderList /
 *              fieldsToRenderItem (api/src/View/<X>/JsonapiView.php), plus the
 *              ids and dates an admin needs to act on a row. Never a secret.
 *   drop       fields a write may never set, on top of the REST API's
 *              stripProtectedFields() (LocationsController adds email_to,
 *              user_id, contact_id)
 *   filters    list-model filter.* states the list tool accepts
 *   site       the front-end view that shows one, if any
 *   rest       what Proclaim's REST API offers for it: rw, r (read-only) or ''
 *              (none); only those tools open with Access Web Services alone
 *   stateArray whether the list model takes an array filter.published (the
 *              others test is_numeric and ignore an array)
 */
final class ProclaimTypes
{
	public const TYPES = [
		'message' => [
			'section'  => 'message',
			'table'    => '#__bsms_studies',
			'model'    => 'Cwmmessage',
			'list'     => 'Cwmmessages',
			'alias'    => 'study',
			'title'    => 'studytitle',
			'label'    => 'message',
			'log'      => 'message',
			'ordering' => ['study.studydate', 'DESC'],
			'listFields' => ['id', 'studytitle', 'alias', 'studydate', 'studynumber', 'studyintro', 'series_id', 'messagetype', 'location_id', 'access', 'published', 'hits', 'language', 'publish_up', 'publish_down'],
			'itemFields' => ['id', 'studytitle', 'alias', 'studydate', 'studynumber', 'secondary_reference', 'studyintro', 'studytext', 'series_id', 'messagetype', 'location_id', 'image', 'thumbnailm', 'comments', 'access', 'published', 'publish_up', 'publish_down', 'hits', 'language', 'ordering', 'download_id', 'params', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string', 'teacher' => 'int', 'series' => 'int', 'messagetype' => 'int', 'location' => 'int', 'year' => 'int', 'language' => 'cmd', 'access' => 'int'],
			'site'     => 'cwmsermon',
			'rest'     => 'rw',
			'stateArray' => true,
		],
		'mediafile' => [
			'section'  => 'mediafile',
			'table'    => '#__bsms_mediafiles',
			'model'    => 'Cwmmediafile',
			'list'     => 'Cwmmediafiles',
			'alias'    => 'mediafile',
			'title'    => '',
			'label'    => 'media file',
			'log'      => 'mediafile',
			'ordering' => ['mediafile.createdate', 'DESC'],
			'listFields' => ['id', 'study_id', 'studytitle', 'server_id', 'server_name', 'createdate', 'plays', 'downloads', 'podcast_id', 'access', 'published', 'language'],
			'itemFields' => ['id', 'study_id', 'studytitle', 'server_id', 'server_name', 'podcast_id', 'createdate', 'plays', 'downloads', 'podcast_downloads', 'hits', 'comment', 'params', 'metadata', 'ordering', 'access', 'published', 'language', 'content_origin', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => ['podcast_guid'],
			'filters'  => ['search' => 'string', 'study_id' => 'int', 'language' => 'cmd'],
			'site'     => null,
			'rest'     => 'rw',
			'stateArray' => true,
		],
		'teacher' => [
			'section'  => 'teacher',
			'table'    => '#__bsms_teachers',
			'model'    => 'Cwmteacher',
			'list'     => 'Cwmteachers',
			'alias'    => 'teacher',
			'title'    => 'teachername',
			'label'    => 'teacher',
			'log'      => 'teacher',
			'ordering' => ['teacher.ordering', 'ASC'],
			'listFields' => ['id', 'teachername', 'alias', 'title', 'image', 'short', 'access', 'published', 'ordering', 'language'],
			'itemFields' => ['id', 'teachername', 'alias', 'title', 'org_name', 'image', 'teacher_thumbnail', 'short', 'information', 'website', 'email', 'phone', 'social_links', 'list_show', 'landing_show', 'access', 'published', 'ordering', 'language', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string', 'language' => 'cmd', 'access' => 'int'],
			'site'     => 'cwmteacher',
			'rest'     => 'rw',
			'stateArray' => true,
		],
		'serie' => [
			'section'  => 'serie',
			'table'    => '#__bsms_series',
			'model'    => 'Cwmserie',
			'list'     => 'Cwmseries',
			'alias'    => 'series',
			'title'    => 'series_text',
			'label'    => 'series',
			'log'      => 'serie',
			'ordering' => ['series.series_text', 'ASC'],
			'listFields' => ['id', 'series_text', 'alias', 'description', 'series_thumbnail', 'teacher', 'location_id', 'access', 'published', 'language', 'ordering'],
			'itemFields' => ['id', 'series_text', 'alias', 'description', 'series_thumbnail', 'image', 'teacher', 'location_id', 'landing_show', 'pc_show', 'access', 'published', 'publish_up', 'publish_down', 'language', 'ordering', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string', 'location' => 'int', 'language' => 'cmd', 'access' => 'int'],
			'site'     => 'cwmseriesdisplay',
			'rest'     => 'rw',
			'stateArray' => true,
		],
		'topic' => [
			'section'  => 'topic',
			'table'    => '#__bsms_topics',
			'model'    => 'Cwmtopic',
			'list'     => 'Cwmtopics',
			'alias'    => 'topic',
			'title'    => 'topic_text',
			'label'    => 'topic',
			'log'      => 'topic',
			'ordering' => ['topic.topic_text', 'ASC'],
			'listFields' => ['id', 'topic_text', 'published', 'access', 'language'],
			'itemFields' => ['id', 'topic_text', 'published', 'access', 'language', 'params', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string', 'language' => 'cmd'],
			'site'     => null,
			'rest'     => 'rw',
			'stateArray' => false,
		],
		'location' => [
			'section'  => 'location',
			'table'    => '#__bsms_locations',
			'model'    => 'Cwmlocation',
			'list'     => 'Cwmlocations',
			'alias'    => 'location',
			'title'    => 'location_text',
			'label'    => 'location',
			'log'      => 'location',
			'ordering' => ['location.location_text', 'ASC'],
			'listFields' => ['id', 'location_text', 'published', 'access', 'language', 'ordering'],
			'itemFields' => ['id', 'location_text', 'address', 'suburb', 'state', 'country', 'postcode', 'telephone', 'webpage', 'image', 'published', 'access', 'language', 'ordering', 'landing_show', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => ['email_to', 'user_id', 'contact_id'],
			'filters'  => ['search' => 'string', 'language' => 'cmd'],
			'site'     => null,
			'rest'     => 'rw',
			'stateArray' => false,
		],
		'messagetype' => [
			'section'  => 'messagetype',
			'table'    => '#__bsms_message_type',
			'model'    => 'Cwmmessagetype',
			'list'     => 'Cwmmessagetypes',
			'alias'    => 'messagetype',
			'title'    => 'message_type',
			'label'    => 'message type',
			'log'      => 'messagetype',
			'ordering' => ['messagetype.message_type', 'ASC'],
			'listFields' => ['id', 'message_type', 'alias', 'published', 'access', 'ordering'],
			'itemFields' => ['id', 'message_type', 'alias', 'published', 'access', 'ordering', 'landing_show', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string'],
			'site'     => null,
			'rest'     => 'rw',
			'stateArray' => false,
		],
		'server' => [
			'section'  => 'server',
			'table'    => '#__bsms_servers',
			'model'    => 'Cwmserver',
			'list'     => 'Cwmservers',
			'alias'    => 'servers',
			'title'    => 'server_name',
			'label'    => 'server',
			'log'      => 'server',
			'ordering' => ['servers.server_name', 'ASC'],
			'listFields' => ['id', 'server_name', 'type', 'location_id', 'published', 'access'],
			'itemFields' => ['id', 'server_name', 'type', 'location_id', 'media', 'params', 'stats_synced_at', 'published', 'access', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string', 'type' => 'string'],
			'site'     => null,
			'rest'     => 'r',
			'stateArray' => false,
		],
		'podcast' => [
			'section'  => 'podcast',
			'table'    => '#__bsms_podcast',
			'model'    => 'Cwmpodcast',
			'list'     => 'Cwmpodcasts',
			'alias'    => 'podcast',
			'title'    => 'title',
			'label'    => 'podcast',
			'log'      => 'podcast',
			'ordering' => ['podcast.title', 'ASC'],
			'listFields' => ['id', 'title', 'description', 'podcastimage', 'filename', 'location_id', 'language', 'access', 'published'],
			'itemFields' => ['id', 'title', 'subtitle', 'description', 'website', 'podcastlink', 'image', 'podcastimage', 'author', 'editor_name', 'copyright', 'filename', 'podcastlimit', 'episodetitle', 'episodesubtitle', 'custom', 'customsubtitle', 'detailstemplateid', 'linktype', 'location_id', 'track_downloads', 'itunes_category', 'itunes_subcategory', 'itunes_explicit', 'itunes_type', 'funding_url', 'funding_text', 'podcast_license', 'podcast_license_url', 'podcast_publisher', 'update_frequency', 'platform_links', 'alternatelink', 'alternateimage', 'language', 'access', 'published', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string', 'location' => 'int', 'language' => 'cmd'],
			'site'     => null,
			'rest'     => 'rw',
			'stateArray' => true,
		],
		'template' => [
			'section'  => 'template',
			'table'    => '#__bsms_templates',
			'model'    => 'Cwmtemplate',
			'list'     => 'Cwmtemplates',
			'alias'    => 'template',
			'title'    => 'title',
			'label'    => 'template',
			'log'      => 'template',
			'ordering' => ['template.title', 'ASC'],
			'listFields' => ['id', 'title', 'type', 'location_id', 'published', 'access'],
			'itemFields' => ['id', 'title', 'type', 'location_id', 'params', 'published', 'access', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string'],
			'site'     => null,
			'rest'     => 'r',
			'stateArray' => false,
		],
		'templatecode' => [
			'section'  => 'templatecode',
			'table'    => '#__bsms_templatecode',
			'model'    => 'Cwmtemplatecode',
			'list'     => 'Cwmtemplatecodes',
			'alias'    => 'templatecode',
			'title'    => 'filename',
			'label'    => 'template code',
			'log'      => 'templatecode',
			'ordering' => ['templatecode.filename', 'ASC'],
			'listFields' => ['id', 'filename', 'type', 'location_id', 'published'],
			'itemFields' => ['id', 'filename', 'type', 'location_id', 'templatecode', 'published', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string'],
			'site'     => null,
			'rest'     => '',
			'stateArray' => false,
		],
		'comment' => [
			'section'  => 'comment',
			'table'    => '#__bsms_comments',
			'model'    => 'Cwmcomment',
			'list'     => 'Cwmcomments',
			'alias'    => 'c',
			'title'    => '',
			'label'    => 'comment',
			'log'      => 'comment',
			'ordering' => ['c.comment_date', 'DESC'],
			'listFields' => ['id', 'study_id', 'full_name', 'comment_date', 'comment_text', 'published', 'access', 'language'],
			'itemFields' => ['id', 'study_id', 'full_name', 'comment_date', 'comment_text', 'published', 'access', 'language', 'checked_out', 'checked_out_time'],
			'drop'     => ['user_email', 'user_id'],
			'filters'  => ['search' => 'string', 'language' => 'cmd'],
			'site'     => null,
			'rest'     => 'r',
			'stateArray' => false,
		],
		'playlist' => [
			'section'  => 'playlist',
			'table'    => '#__bsms_playlists',
			'model'    => 'Cwmplaylist',
			'list'     => 'Cwmplaylists',
			'alias'    => 'p',
			'title'    => 'title',
			'label'    => 'playlist',
			'log'      => 'playlist',
			'ordering' => ['p.title', 'ASC'],
			'listFields' => ['id', 'title', 'remote_playlist_id', 'server_id', 'series_id', 'sync_enabled', 'writeback_enabled', 'last_sync', 'published', 'access', 'ordering'],
			'itemFields' => ['id', 'title', 'alias', 'description', 'remote_playlist_id', 'server_id', 'series_id', 'default_settings', 'sync_enabled', 'writeback_enabled', 'last_sync', 'params', 'published', 'access', 'language', 'ordering', 'created', 'created_by', 'modified', 'checked_out', 'checked_out_time'],
			'drop'     => [],
			'filters'  => ['search' => 'string'],
			'site'     => null,
			'rest'     => 'r',
			'stateArray' => false,
		],
	];

	public static function get(string $type): array
	{
		if (!isset(self::TYPES[$type])) {
			throw new \InvalidArgumentException('Unknown Proclaim record type "' . $type . '". Known: ' . implode(', ', array_keys(self::TYPES)) . '.');
		}

		return self::TYPES[$type] + ['type' => $type];
	}
}
