<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Phoca Gallery MCP add-on. Built against Phoca Gallery 6.1.8 (Jan Pavelka,
 * 7 December 2026) on Joomla 6.2.2.
 *
 * WHY THIS ADD-ON IS FREE. Phoca Gallery is free (GPL) with no paid edition,
 * so MCP access to it is free too.
 *
 * How the tools run Phoca Gallery's own code, and the five things in it that
 * shaped them, are in Tools\PhocaGalleryBootTrait.
 *
 * ---------------------------------------------------------------------------
 * LEFT OUT, ONE LINE EACH
 * ---------------------------------------------------------------------------
 *
 *   - Picasa import: Google closed the Picasa Web Albums API.
 *   - Facebook import and Facebook users: the access token comes from
 *     Facebook's sign-in popup in a browser.
 *   - Themes screen: its install task has no code behind it in 6.1.8.
 *   - Cooliris: the Cooliris / PicLens service closed.
 *   - Options → Permissions: core's list_component_permissions /
 *     set_component_permission already cover com_phocagallery.
 */
final class Csmcpforjphocagallery extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		// Diagnostics.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Diagnostics\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Diagnostics\QueryTableTool::class,

		// Options.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Settings\GetSettingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Settings\SetSettingsTool::class,

		// Categories.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\ListCategoriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\GetCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\CreateCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\UpdateCategoryTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\SetCategoryStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\DeleteCategoriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\BatchCategoriesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories\ImportImgurAlbumTool::class,

		// Images.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\ListImagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\GetImageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\CreateImageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\UpdateImageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\SetImageStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\DeleteImagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\BatchImagesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images\ImportYoutubeTool::class,

		// Files under images/phocagallery.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Files\ListFolderTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Files\CreateFolderTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Files\UploadImageTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Files\AddImagesFromFolderTool::class,

		// Thumbnails.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Thumbnails\CreateThumbnailsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Thumbnails\DeleteThumbnailsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Thumbnails\RotateImageTool::class,

		// Ordering.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ordering\ReorderItemsTool::class,

		// Comments.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments\ListCommentsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments\CreateCommentTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments\UpdateCommentTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments\SetCommentStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Comments\DeleteCommentsTool::class,

		// Ratings.
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ratings\ListRatingsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ratings\RateItemTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ratings\DeleteRatingsTool::class,

		// Tags (Phoca Gallery's own).
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Tags\ListTagsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Tags\SetTagTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Tags\DeleteTagsTool::class,

		// Users (avatars, approval).
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Users\ListUsersTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Users\SetUserTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Users\ApproveAllTool::class,

		// Styles (CSS).
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles\ListStylesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles\GetStyleTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles\SetStyleTool::class,
		\Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles\DeleteStylesTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		/*
		 * Runs on EVERY request. RegisterToolsEvent lives in com_csmcpforj; a bare
		 * ::EVENT_NAME access would autoload it and fatal the whole site (front end
		 * and administrator) when MCP for J is not installed. class_exists()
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
