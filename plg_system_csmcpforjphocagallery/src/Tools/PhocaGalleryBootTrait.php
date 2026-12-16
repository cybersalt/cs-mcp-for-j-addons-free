<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * Shared orientation and safety rails for every Phoca Gallery tool.
 *
 * Built against Phoca Gallery 6.1.8 (Jan Pavelka, 7 December 2026) on Joomla
 * 6.2.2. Phoca Gallery 5.1.x on Joomla 5 has the same tables and library.
 *
 * ---------------------------------------------------------------------------
 * HOW THESE TOOLS RUN PHOCA GALLERY
 * ---------------------------------------------------------------------------
 *
 * Phoca Gallery's administrator is a legacy component (no service provider):
 * its models are PhocaGalleryCpModel* classes in administrator/components/
 * com_phocagallery/models, its tables Table* classes in tables/, its library
 * is loaded with phocagalleryimport(). pgRun() loads all of that and runs the
 * tool's work inside an administrator application whose identity is the MCP
 * token's account and whose request is empty (PhocaGalleryAdminApplication),
 * so Phoca Gallery's own checks see that account and nothing from the MCP
 * call reads as a form post.
 *
 * ---------------------------------------------------------------------------
 * FIVE THINGS IN PHOCA GALLERY'S OWN CODE THAT SHAPED THESE TOOLS
 * ---------------------------------------------------------------------------
 *
 *   1. THUMBNAILS END THE REQUEST. PhocaGalleryFileThumbnail::
 *      getOrCreateThumbnail() renders a "creating thumbnails" page and calls
 *      exit unless it is called with $frontUpload = 1, and the image save
 *      calls it that way. So image saves run with task = save2new (the one
 *      case where the save skips thumbnails) and pgCreateThumbnails() then
 *      makes them with $frontUpload = 1, which returns a status instead.
 *
 *   2. AN IMAGE SAVE WITHOUT "tags" DELETES ITS TAGS. The image model always
 *      calls PhocaGalleryTag::storeTags($data['tags'] ?? []). Every image
 *      write here sends the image's current tags unless the caller sends new
 *      ones.
 *
 *   3. UPLOAD AND ADD-FROM-FOLDER ARE FORM HANDLERS. They read the posted
 *      request, echo, redirect and jexit. The tools call what they call:
 *      PhocaGalleryFileUpload::canUpload() (type, size, resolution, re-encode
 *      to strip payloads, XSS scan) for uploads, and the multiple-add model's
 *      own folder walk for add-from-folder.
 *
 *   4. A REFUSED CATEGORY DELETE REDIRECTS. The category model redirects when
 *      a category still has subcategories or images. The tool checks both
 *      first and only hands Phoca Gallery categories it will delete.
 *
 *   5. DELETING AN IMAGE KEEPS THE ORIGINAL FILE. Phoca Gallery deletes the
 *      row and the thumbnails, never the original in images/phocagallery.
 *      (Its check for "another image uses the same file" runs the wrong
 *      query, so it always deletes the thumbnails; the tool keeps them when
 *      another image still uses the file.)
 *
 * ---------------------------------------------------------------------------
 * PERMISSIONS
 * ---------------------------------------------------------------------------
 *
 * Phoca Gallery's access.xml has component-level actions only: core.manage
 * (its admin), core.create, core.edit, core.edit.state, core.delete,
 * core.admin (Options). Every tool needs core.manage and then the action its
 * admin screen would check. Phoca Gallery's front-end category rights
 * (accessuserid, uploaduserid, deleteuserid) are reported and editable, not
 * used to authorise these administrator tools.
 */
trait PhocaGalleryBootTrait
{
	private static ?bool $pgInstalledCache = null;

	private static ?array $pgTableListCache = null;

	private static bool $pgBooted = false;

	/** phocagallery_<area>, so a Tool access rule can pick out this add-on's areas. */
	public function getCategory(): string
	{
		return 'phocagallery_' . parent::getCategory();
	}

	// -----------------------------------------------------------------------
	// Presence
	// -----------------------------------------------------------------------

	protected function pgInstalled(): bool
	{
		if (self::$pgInstalledCache !== null) {
			return self::$pgInstalledCache;
		}

		self::$pgInstalledCache = is_file(JPATH_ADMINISTRATOR . '/components/com_phocagallery/libraries/loader.php')
			&& $this->pgTableExists('phocagallery')
			&& $this->pgTableExists('phocagallery_categories');

		return self::$pgInstalledCache;
	}

	protected function pgNotInstalledError(): ToolResult
	{
		return ToolResult::json([
			'ok'    => false,
			'error' => 'Phoca Gallery (com_phocagallery) is not installed on this site, or its tables are missing.',
			'note'  => 'Phoca Gallery is free: www.phoca.cz/phocagallery. This add-on was built against Phoca Gallery 6.1.8.',
		], true);
	}

	protected function pgVersion(): ?string
	{
		$raw = (string) $this->db->setQuery(
			"SELECT manifest_cache FROM " . $this->db->quoteName('#__extensions') . " WHERE type = 'component' AND element = 'com_phocagallery'"
		)->loadResult();

		$decoded = json_decode($raw, true);

		return \is_array($decoded) && !empty($decoded['version']) ? (string) $decoded['version'] : null;
	}

	/** $name without the prefix, e.g. 'phocagallery_categories'. */
	protected function pgTableExists(string $name): bool
	{
		if (self::$pgTableListCache === null) {
			self::$pgTableListCache = $this->db->getTableList();
		}

		return \in_array($this->db->getPrefix() . $name, self::$pgTableListCache, true);
	}

	protected function pgCount(string $table, string $where = ''): int
	{
		return (int) $this->db->setQuery(
			'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__' . $table) . ($where !== '' ? ' WHERE ' . $where : '')
		)->loadResult();
	}

	/** Phoca Gallery's saved Options, straight from #__extensions. A setting never saved is absent and config.xml's default applies. */
	protected function pgParams(): Registry
	{
		$raw = (string) $this->db->setQuery(
			"SELECT params FROM " . $this->db->quoteName('#__extensions') . " WHERE type = 'component' AND element = 'com_phocagallery'"
		)->loadResult();

		return new Registry($raw !== '' ? $raw : '{}');
	}

	// -----------------------------------------------------------------------
	// Access
	// -----------------------------------------------------------------------

	/**
	 * Phoca Gallery's administrator: core.manage on com_phocagallery (what its
	 * admin entry point checks), then each further action named.
	 */
	protected function pgRequire(User $actor, string ...$actions): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new \RuntimeException('Phoca Gallery tools require an authenticated user.');
		}

		if (!$actor->authorise('core.manage', 'com_phocagallery')) {
			throw new \RuntimeException('This account lacks core.manage on com_phocagallery, which Phoca Gallery\'s administrator requires.');
		}

		foreach ($actions as $action) {
			if (!$actor->authorise($action, 'com_phocagallery')) {
				throw new \RuntimeException('This account is not granted ' . $action . ' on com_phocagallery.');
			}
		}
	}

	// -----------------------------------------------------------------------
	// Running Phoca Gallery's own code
	// -----------------------------------------------------------------------

	/**
	 * Run $fn inside an administrator application with $input as its request
	 * and the MCP account as its identity, with Phoca Gallery's library,
	 * tables, forms and language loaded; then restore.
	 *
	 * @template T
	 * @param  callable():T $fn
	 * @return T
	 */
	protected function pgRun(User $actor, callable $fn, array $input = [])
	{
		$original = Factory::$application;
		$obLevel  = ob_get_level();

		try {
			$container = Factory::getContainer();
			// Joomla 5's application wants its CMS Input class; Joomla 6 only has the framework one.
			$in    = class_exists(\Joomla\CMS\Input\Input::class) ? new \Joomla\CMS\Input\Input($input) : new \Joomla\Input\Input($input);
			$admin = new PhocaGalleryAdminApplication($in, $container->get('config'), null, $container);
			$admin->setDispatcher($container->get(\Joomla\Event\DispatcherInterface::class));
			$admin->setLogger($container->get(\Psr\Log\LoggerInterface::class));
			$admin->setSession($container->get(\Joomla\Session\SessionInterface::class));
			$admin->setUserFactory($container->get(\Joomla\CMS\User\UserFactoryInterface::class));
			$admin->setMenuFactory($container->get(\Joomla\CMS\Menu\MenuFactoryInterface::class));
			$admin->loadLanguage();
			$admin->loadIdentity($actor);
			Factory::$application = $admin;

			$this->pgBoot();

			$lang = $admin->getLanguage();
			$lang->load('com_phocagallery', JPATH_ADMINISTRATOR) || $lang->load('com_phocagallery', JPATH_ADMINISTRATOR . '/components/com_phocagallery');
			$lang->load('com_phocagallery.sys', JPATH_ADMINISTRATOR) || $lang->load('com_phocagallery.sys', JPATH_ADMINISTRATOR . '/components/com_phocagallery');

			return $fn();
		} finally {
			Factory::$application = $original;

			// Phoca Gallery's image library echoes progress text when called
			// the administrator way; an exception in between would leave a
			// buffer open and swallow our response.
			while (ob_get_level() > $obLevel) {
				ob_end_clean();
			}
		}
	}

	/** What Phoca Gallery's admin entry point (phocagallery.php) loads, minus the HTML renderers. */
	private function pgBoot(): void
	{
		if (self::$pgBooted) {
			return;
		}

		$base = JPATH_ADMINISTRATOR . '/components/com_phocagallery';

		if (!class_exists('PhocaGalleryLoader', false)) {
			require_once $base . '/libraries/loader.php';
		}

		require_once $base . '/libraries/autoloadPhoca.php';

		foreach ([
			'phocagallery.utils.settings', 'phocagallery.utils.utils', 'phocagallery.utils.exception',
			'phocagallery.category.category', 'phocagallery.path.path', 'phocagallery.file.file',
			'phocagallery.file.filefolder', 'phocagallery.file.filethumbnail', 'phocagallery.file.fileupload',
			'phocagallery.render.renderprocess', 'phocagallery.text.text', 'phocagallery.image.image',
			'phocagallery.access.access', 'phocagallery.tag.tag', 'phocagallery.geo.geo',
		] as $lib) {
			\phocagalleryimport($lib);
		}

		\Joomla\CMS\Table\Table::addIncludePath($base . '/tables');
		\Joomla\CMS\Form\Form::addFormPath($base . '/models/forms');
		\Joomla\CMS\Form\FormHelper::addFieldPath($base . '/models/fields');

		self::$pgBooted = true;
	}

	/**
	 * One of Phoca Gallery's administrator models (inside pgRun()), e.g.
	 * pgModel('PhocaGalleryImg') for PhocaGalleryCpModelPhocaGalleryImg.
	 */
	protected function pgModel(string $name): object
	{
		$class = 'PhocaGalleryCpModel' . $name;

		if (!class_exists($class, false)) {
			$file = JPATH_ADMINISTRATOR . '/components/com_phocagallery/models/' . strtolower($name) . '.php';

			if (!is_file($file)) {
				throw new \RuntimeException('Phoca Gallery\'s ' . $name . ' model is missing (' . basename($file) . ').');
			}

			require_once $file;
		}

		return new $class(['ignore_request' => true]);
	}

	/** One of Phoca Gallery's tables (inside pgRun()), e.g. 'PhocaGallery', 'PhocaGalleryC', 'PhocaGalleryTag'. */
	protected function pgTable(string $name): \Joomla\CMS\Table\Table
	{
		$table = \Joomla\CMS\Table\Table::getInstance($name, 'Table');

		if (!$table) {
			throw new \RuntimeException('Phoca Gallery\'s ' . $name . ' table class could not be loaded.');
		}

		return $table;
	}

	/**
	 * The filter Phoca Gallery's forms put on their HTML fields
	 * (filter="ComponentHelper::filterText"): the Text Filters from Global
	 * Configuration for the current account's groups. Inside pgRun() the
	 * current account is the MCP token's. Only the keys named and present.
	 */
	/**
	 * A plain-text field (title, geo title, meta, author...): tags removed the
	 * way Joomla's form does for a field with no filter, because Phoca Gallery
	 * prints several of these into its pages unescaped.
	 */
	protected function pgPlain(string $value): string
	{
		return trim((string) \Joomla\CMS\Filter\InputFilter::getInstance()->clean($value, 'string'));
	}

	protected function pgFilterText(array $data, array $keys): array
	{
		foreach ($keys as $key) {
			if (isset($data[$key]) && \is_string($data[$key])) {
				$data[$key] = \Joomla\CMS\Component\ComponentHelper::filterText($data[$key]);
			}
		}

		return $data;
	}

	/** A model's error, or the default. */
	protected function pgModelError(object $model, string $default): string
	{
		$error = method_exists($model, 'getError') ? $model->getError() : '';

		if ($error instanceof \Throwable) {
			$error = $error->getMessage();
		}

		$error = trim(strip_tags(str_replace('<br />', ' ', (string) $error)));

		return $error !== '' ? $error : $default;
	}

	// -----------------------------------------------------------------------
	// Rows
	// -----------------------------------------------------------------------

	protected function pgImageRow(int $id): ?array
	{
		return $id > 0
			? ($this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__phocagallery') . ' WHERE id = ' . $id)->loadAssoc() ?: null)
			: null;
	}

	protected function pgCategoryRow(int $id): ?array
	{
		return $id > 0
			? ($this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__phocagallery_categories') . ' WHERE id = ' . $id)->loadAssoc() ?: null)
			: null;
	}

	/** @return int[] the image's tag ids */
	protected function pgImageTagIds(int $imageId): array
	{
		return array_map('intval', $this->db->setQuery(
			'SELECT tagid FROM ' . $this->db->quoteName('#__phocagallery_tags_ref') . ' WHERE imgid = ' . $imageId . ' ORDER BY id'
		)->loadColumn() ?: []);
	}

	/** @param int[] $ids @return array<int,string> id => title for the ids that exist */
	protected function pgTagTitles(array $ids): array
	{
		$ids = array_values(array_filter(array_map('intval', $ids)));

		if (!$ids) {
			return [];
		}

		return $this->db->setQuery(
			'SELECT id, title FROM ' . $this->db->quoteName('#__phocagallery_tags') . ' WHERE id IN (' . implode(',', $ids) . ')'
		)->loadAssocList('id', 'title') ?: [];
	}

	/** @param int[] $ids @return array<int,array{id:int,name:string,username:string}> */
	protected function pgUsers(array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));

		if (!$ids) {
			return [];
		}

		$out = [];

		foreach ($this->db->setQuery(
			'SELECT id, name, username FROM ' . $this->db->quoteName('#__users') . ' WHERE id IN (' . implode(',', $ids) . ')'
		)->loadAssocList() ?: [] as $u) {
			$out[(int) $u['id']] = ['id' => (int) $u['id'], 'name' => (string) $u['name'], 'username' => (string) $u['username']];
		}

		return $out;
	}

	/** Phoca Gallery stores a category's front-end rights as "1,2,3" (-1 = all registered users, -2 = nobody, 0 = not set). */
	protected function pgRightIds(?string $value): array
	{
		$value = trim((string) $value);

		return $value === '' ? [] : array_map('intval', explode(',', $value));
	}

	/** A right list for output: special values named, user ids resolved. */
	protected function pgDescribeRight(?string $value): array
	{
		$ids     = $this->pgRightIds($value);
		$users   = $this->pgUsers($ids);
		$special = [];

		foreach ($ids as $id) {
			if ($id === 0) {
				$special[] = 'not set (viewing then follows the access level; upload and delete stay closed)';
			} elseif ($id === -1) {
				$special[] = 'all registered users';
			} elseif ($id === -2) {
				$special[] = 'nobody';
			}
		}

		return ['raw' => (string) $value, 'special' => $special, 'users' => array_values($users)];
	}

	/** An image hosted elsewhere (Imgur, the old Picasa / Facebook imports): extid holds that service's id. */
	protected function pgIsExternal(array $row): bool
	{
		$ext = (string) ($row['extid'] ?? '');

		return $ext !== '' && $ext !== '0';
	}

	/** An image's extlink1/extlink2 column ("link|title|target|icon") as an object. */
	protected function pgDecodeLink(?string $value): ?array
	{
		$value = (string) $value;

		if ($value === '' || $value === '|||') {
			return null;
		}

		$p = explode('|', $value) + ['', '', '', ''];

		// The form always saves all four parts; no link and no title = no link.
		if ($p[0] === '' && $p[1] === '') {
			return null;
		}

		return ['link' => $p[0], 'title' => $p[1], 'target' => $p[2], 'icon' => $p[3]];
	}

	// -----------------------------------------------------------------------
	// Files under images/phocagallery
	// -----------------------------------------------------------------------

	protected function pgImagesRoot(): string
	{
		return JPATH_ROOT . '/images/phocagallery';
	}

	/**
	 * A path relative to images/phocagallery, checked: no "..", no leading
	 * slash, no backslash or control characters, and (for the parts that
	 * exist) no symlink out of the folder. Returns it normalised, without
	 * leading or trailing slashes; '' is the root itself.
	 */
	protected function pgSafeRelPath(string $rel): string
	{
		$rel = trim(str_replace('\\', '/', $rel));

		if (preg_match('/[\x00-\x1F\x7F]/', $rel)) {
			throw new \InvalidArgumentException('The path contains control characters.');
		}

		$rel = trim(preg_replace('#/+#', '/', $rel), '/');

		if ($rel === '') {
			return '';
		}

		foreach (explode('/', $rel) as $part) {
			// ":" (Windows streams) and a trailing dot or space (Windows drops them) are refused too.
			if ($part === '' || $part === '.' || $part === '..' || str_contains($part, ':') || preg_match('/[. ]$/', $part)) {
				throw new \InvalidArgumentException('"' . $rel . '" is not a valid path inside images/phocagallery.');
			}
		}

		$root = realpath($this->pgImagesRoot());

		if ($root === false) {
			throw new \RuntimeException('images/phocagallery does not exist on this site.');
		}

		// The deepest part that exists must resolve inside the root.
		$probe = $this->pgImagesRoot() . '/' . $rel;

		while (!file_exists($probe) && $probe !== $this->pgImagesRoot()) {
			$probe = \dirname($probe);
		}

		$real = realpath($probe);

		if ($real === false || ($real !== $root && !str_starts_with($real . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR))) {
			throw new \InvalidArgumentException('"' . $rel . '" leads outside images/phocagallery.');
		}

		return $rel;
	}

	/**
	 * A new folder's name: plain names only (Phoca Gallery refuses names its
	 * input filter would change), never "thumbs", never starting with a dot
	 * (.htaccess, .well-known), never web.config.
	 */
	protected function pgCheckFolderName(string $part): void
	{
		if (!preg_match('/^[\p{L}\p{N} _.\-]{1,100}$/u', $part) || $part === 'thumbs' || $part[0] === '.'
			|| preg_match('/[. ]$/', $part) || strtolower($part) === 'web.config') {
			throw new \InvalidArgumentException('"' . $part . '" is not a usable folder name (letters, digits, space, _ . -; not "thumbs"; not starting or ending with a dot).');
		}
	}

	/**
	 * Create images/phocagallery/<rel> (and any missing parents) the way
	 * Phoca Gallery's "Create folder" does: its folder permission setting,
	 * then PhocaGalleryFile::hardenFolder() (index.html, and .htaccess /
	 * web.config against running scripts when "Harden folder" is on).
	 * Inside pgRun(). Returns false when it already existed.
	 */
	protected function pgMakeFolder(string $rel): bool
	{
		$rel = $this->pgSafeRelPath($rel);

		if ($rel === '') {
			return false;
		}

		$abs = $this->pgImagesRoot() . '/' . $rel;

		if (is_dir($abs)) {
			return false;
		}

		if (file_exists($abs)) {
			throw new \InvalidArgumentException('images/phocagallery/' . $rel . ' exists and is a file.');
		}

		$perm = match ((int) \Joomla\CMS\Component\ComponentHelper::getParams('com_phocagallery')->get('folder_permissions', 755)) {
			777     => 0777,
			705     => 0705,
			666     => 0666,
			644     => 0644,
			default => 0755,
		};

		// Each new level gets Phoca Gallery's hardening, as if made one by one in its folder screen.
		$built = '';

		foreach (explode('/', $rel) as $part) {
			$built .= ($built === '' ? '' : '/') . $part;
			$path   = $this->pgImagesRoot() . '/' . $built;

			if (!is_dir($path)) {
				$this->pgCheckFolderName($part);

				if (!\Joomla\Filesystem\Folder::create($path, $perm)) {
					throw new \RuntimeException('Could not create images/phocagallery/' . $built . '.');
				}

				\PhocaGalleryFile::hardenFolder($path);
			}
		}

		return true;
	}

	/**
	 * The original file and its three thumbnails, as Phoca Gallery names them
	 * (folder/thumbs/phoca_thumb_s_<file>): paths relative to the site root,
	 * whether each exists, the original's size and pixel size.
	 */
	protected function pgFileInfo(string $filename): array
	{
		$filename = ltrim($filename, '/');
		$dir      = \dirname($filename);
		$dir      = $dir === '.' ? '' : $dir . '/';
		$base     = basename($filename);
		$origAbs  = $this->pgImagesRoot() . '/' . $filename;
		$exists   = $filename !== '' && is_file($origAbs);
		$out      = [
			'original'        => 'images/phocagallery/' . $filename,
			'original_exists' => $exists,
			'bytes'           => $exists ? (int) filesize($origAbs) : null,
			'width'           => null,
			'height'          => null,
			'thumbnails'      => [],
		];

		if ($exists) {
			$size = @getimagesize($origAbs);

			if (\is_array($size)) {
				$out['width']  = (int) $size[0];
				$out['height'] = (int) $size[1];
			}
		}

		foreach (['small' => 's', 'medium' => 'm', 'large' => 'l'] as $name => $letter) {
			$rel                       = 'images/phocagallery/' . $dir . 'thumbs/phoca_thumb_' . $letter . '_' . $base;
			$out['thumbnails'][$name] = ['path' => $rel, 'exists' => $filename !== '' && is_file(JPATH_ROOT . '/' . $rel)];
		}

		return $out;
	}

	/**
	 * Make an image file's thumbnails with Phoca Gallery's own code and its
	 * Options (sizes, crop, watermark, quality), as the image save does
	 * (inside pgRun()). $recreate deletes the existing ones first, as
	 * Phoca Gallery's "Recreate thumbnails" does.
	 *
	 * @return array{status:string,thumbnails:array}
	 */
	protected function pgCreateThumbnails(string $filename, bool $recreate): array
	{
		if ($recreate) {
			\PhocaGalleryFileThumbnail::deleteFileThumbnail($filename, 1, 1, 1);
		}

		if (!(int) \Joomla\CMS\Component\ComponentHelper::getParams('com_phocagallery')->get('enable_thumb_creation', 1)) {
			return ['status' => 'thumbnail creation is switched off in Phoca Gallery\'s Options (enable_thumb_creation)', 'thumbnails' => $this->pgFileInfo($filename)['thumbnails']];
		}

		if (!is_file($this->pgImagesRoot() . '/' . ltrim($filename, '/'))) {
			return ['status' => 'the original file does not exist, so no thumbnails can be made', 'thumbnails' => $this->pgFileInfo($filename)['thumbnails']];
		}

		// $frontUpload = 1: return a status instead of rendering a page and exiting.
		$result = \PhocaGalleryFileThumbnail::getOrCreateThumbnail($filename, '', 1, 1, 1, 1);
		$status = \is_string($result) ? $result : '';
		$thumbs = $this->pgFileInfo($filename)['thumbnails'];
		$all    = $thumbs['small']['exists'] && $thumbs['medium']['exists'] && $thumbs['large']['exists'];

		if ($status === '' || $status === 'Success') {
			$status = $all ? 'ok' : 'Phoca Gallery made no new thumbnails';
		} elseif ($status === 'ThumbnailExists') {
			$status = 'ok (they already existed)';
		} else {
			$status = 'Phoca Gallery reported: ' . $status;
		}

		return ['status' => $status, 'thumbnails' => $thumbs];
	}

	// -----------------------------------------------------------------------
	// Output
	// -----------------------------------------------------------------------

	protected function pgFormatImage(array $row, bool $full = false): array
	{
		$out = [
			'id'          => (int) $row['id'],
			'title'       => (string) $row['title'],
			'alias'       => (string) $row['alias'],
			'category_id' => (int) $row['catid'],
			'filename'    => (string) $row['filename'],
			'external'    => $this->pgIsExternal($row),
			'published'   => (int) $row['published'],
			'approved'    => (int) $row['approved'],
			'ordering'    => (int) $row['ordering'],
			'hits'        => (int) $row['hits'],
			'date'        => (string) $row['date'],
			'language'    => (string) $row['language'],
			'owner_id'    => (int) $row['userid'],
		];

		if (!$full) {
			return $out;
		}

		$tagIds   = $this->pgImageTagIds((int) $row['id']);

		return $out + [
			'description'       => (string) $row['description'],
			'latitude'          => (string) $row['latitude'],
			'longitude'         => (string) $row['longitude'],
			'zoom'              => (int) $row['zoom'],
			'geotitle'          => (string) $row['geotitle'],
			'videocode'         => (string) $row['videocode'],
			'vm_product_id'     => (int) $row['vmproductid'],
			'pc_product_id'     => (int) $row['pcproductid'],
			'link1'             => $this->pgDecodeLink($row['extlink1'] ?? ''),
			'link2'             => $this->pgDecodeLink($row['extlink2'] ?? ''),
			'metakey'           => (string) $row['metakey'],
			'metadesc'          => (string) $row['metadesc'],
			'metadata'          => $this->pgMetadataOut($row['metadata'] ?? ''),
			'tags'              => array_map(static fn ($id, $title) => ['id' => (int) $id, 'title' => (string) $title], array_keys($t = $this->pgTagTitles($tagIds)), $t),
			'external_image'    => $this->pgIsExternal($row)
				? ['ext_id' => (string) $row['extid'], 'large' => (string) $row['extl'], 'medium' => (string) $row['extm'], 'small' => (string) $row['exts'], 'original' => (string) $row['exto'], 'width' => (string) $row['extw'], 'height' => (string) $row['exth']]
				: null,
			'original_size'     => (int) $row['imgorigsize'],
			'files'             => $this->pgIsExternal($row) ? null : $this->pgFileInfo((string) $row['filename']),
			'checked_out'       => (int) $row['checked_out'],
		];
	}

	protected function pgFormatCategory(array $row, bool $full = false): array
	{
		$out = [
			'id'        => (int) $row['id'],
			'title'     => (string) $row['title'],
			'alias'     => (string) $row['alias'],
			'parent_id' => (int) $row['parent_id'],
			'published' => (int) $row['published'],
			'approved'  => (int) $row['approved'],
			'access'    => (int) $row['access'],
			'ordering'  => (int) $row['ordering'],
			'owner_id'  => (int) $row['owner_id'],
			'userfolder' => (string) $row['userfolder'],
			'hits'      => (int) $row['hits'],
			'language'  => (string) $row['language'],
		];

		if (!$full) {
			return $out;
		}


		return $out + [
			'description'   => (string) $row['description'],
			'image_id'      => (int) $row['image_id'],
			'date'          => (string) $row['date'],
			'latitude'      => (string) $row['latitude'],
			'longitude'     => (string) $row['longitude'],
			'zoom'          => (int) $row['zoom'],
			'geotitle'      => (string) $row['geotitle'],
			'rights'        => [
				'view'   => $this->pgDescribeRight($row['accessuserid']),
				'upload' => $this->pgDescribeRight($row['uploaduserid']),
				'delete' => $this->pgDescribeRight($row['deleteuserid']),
			],
			'imgur'         => ['client_id_set' => (string) $row['imgurclient'] !== '', 'album' => (string) $row['imguralbum']],
			'metakey'       => (string) $row['metakey'],
			'metadesc'      => (string) $row['metadesc'],
			'metadata'      => $this->pgMetadataOut($row['metadata'] ?? ''),
			'params'        => (new Registry((string) ($row['params'] ?? '')))->toArray(),
			'checked_out'   => (int) $row['checked_out'],
		];
	}

	// -----------------------------------------------------------------------
	// Arguments
	// -----------------------------------------------------------------------

	protected function pgLimit(array $arguments, int $default = 50, int $max = 500): int
	{
		return max(1, min($max, (int) ($arguments['limit'] ?? $default)));
	}

	protected function pgOffset(array $arguments): int
	{
		return max(0, (int) ($arguments['offset'] ?? 0));
	}

	/** @return int[] positive, unique */
	protected function pgIds(array $arguments, string $key = 'ids', int $max = 200): array
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments[$key] ?? [])), static fn (int $i): bool => $i > 0)));

		if (!$ids) {
			throw new \InvalidArgumentException($key . ' is required: a list of ids.');
		}

		if (\count($ids) > $max) {
			throw new \InvalidArgumentException('At most ' . $max . ' ids per call.');
		}

		return $ids;
	}

	/** Phoca Gallery's robots list (metadata.robots): '' = global, then 0..4. */
	protected const PG_ROBOTS = ['global' => '', 'index, follow' => '0', 'noindex, follow' => '1', 'index, nofollow' => '2', 'noindex, nofollow' => '3', 'no robots tag' => '4'];

	protected function pgRobotsSchema(): array
	{
		return ['type' => 'string', 'enum' => array_keys(self::PG_ROBOTS), 'description' => 'Search engine robots for this item; "global" uses the site setting.'];
	}

	protected function pgRobotsValue(string $choice): string
	{
		if (!\array_key_exists($choice, self::PG_ROBOTS)) {
			throw new \InvalidArgumentException('robots must be one of: ' . implode(', ', array_keys(self::PG_ROBOTS)) . '.');
		}

		return self::PG_ROBOTS[$choice];
	}

	/** metadata as stored, with robots shown by name. */
	protected function pgMetadataOut(?string $raw): array
	{
		$meta = (new Registry((string) $raw))->toArray();

		if (\array_key_exists('robots', $meta)) {
			$name           = array_search((string) $meta['robots'], self::PG_ROBOTS, true);
			$meta['robots'] = $name !== false ? $name : (string) $meta['robots'];
		}

		return $meta;
	}

	/** A language tag for an item: '*' or an installed content language. */
	protected function pgLanguage(string $tag): string
	{
		if ($tag === '*' || $tag === '') {
			return '*';
		}

		$exists = (int) $this->db->setQuery(
			'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__languages') . ' WHERE lang_code = ' . $this->db->quote($tag)
		)->loadResult();

		if (!$exists) {
			throw new \InvalidArgumentException('Language "' . $tag . '" is not a content language on this site (use "*" for all).');
		}

		return $tag;
	}

	/** A Joomla access level that exists. */
	protected function pgAccessLevel(int $level): int
	{
		if (!(int) $this->db->setQuery('SELECT COUNT(*) FROM ' . $this->db->quoteName('#__viewlevels') . ' WHERE id = ' . $level)->loadResult()) {
			throw new \InvalidArgumentException('Access level ' . $level . ' does not exist.');
		}

		return $level;
	}
}
