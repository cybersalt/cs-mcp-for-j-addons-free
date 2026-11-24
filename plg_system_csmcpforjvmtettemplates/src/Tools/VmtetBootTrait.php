<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Shared orientation for the VMT / ET template tools: which templates on this
 * site are ours, where their files actually live, whether VirtueMart is in the
 * picture, and the path jail every file operation routes through.
 *
 * ---------------------------------------------------------------------------
 * 1. TEMPLATES LIVE AT THE LEGACY PATH
 * ---------------------------------------------------------------------------
 *
 * VMT and ET templates are installed to `templates/<element>/`, the Joomla 3
 * layout, on every Joomla version. Their manifests declare no `<media>`
 * element, so Joomla never creates `media/templates/site/<element>/` for them
 * and that directory does not exist. Verified against a live QStore install:
 * `templates/qstore/css/template.css` returns 200 while
 * `media/templates/site/qstore/css/template.css` returns 404.
 *
 * ---------------------------------------------------------------------------
 * 2. DETECTION IS BY CAPABILITY, NOT BY BRAND
 * ---------------------------------------------------------------------------
 *
 * Do not branch on "is this VMT or ET". The brand boundary leaks: ET/Captiva
 * ships `<name>captivashop</name>` and carries the `vmtproductslider` and
 * `vmtproductimages` fieldsets — an ET-branded VirtueMart template — and there
 * are at least a dozen more ET shop templates like it. The question that
 * actually matters is answered by one filesystem probe:
 *
 *     is_dir(templates/<element>/html/com_virtuemart)
 *
 * `vmtetIsVirtueMartIntegrated()` is that probe. Brand is reported as display
 * metadata and nothing keys on it.
 *
 * ---------------------------------------------------------------------------
 * 3. `<name>` IS NOT AN IDENTIFIER
 * ---------------------------------------------------------------------------
 *
 * Live Avant ships `<name>Avant</name>` from the folder `avant`; every other
 * template observed ships lowercase; Captiva ships `captivashop` while the
 * product is sold as "Captiva". The stable key is the folder name, which is
 * what Joomla stores in `#__extensions.element` and `#__template_styles.template`.
 * Every tool here keys on that and treats `<name>` as a label.
 *
 * ---------------------------------------------------------------------------
 * 4. THE VERSION FIELD IS NOT CLEAN SEMVER
 * ---------------------------------------------------------------------------
 *
 * Observed `<version>` values include `5.4.8`, `6.1.3.1`, `07.06.2024 5.0.2`
 * (date-prefixed) and `31.10.2023 4.3.4/4.2.0` (date-prefixed AND a dual
 * Joomla/VirtueMart pair). `vmtetNormaliseVersion()` strips the leading date
 * and takes the first half of a `a/b` pair before any comparison. The messy
 * forms are legacy 2023-2024 builds; the modernised fleet is clean.
 *
 * ---------------------------------------------------------------------------
 * 5. PATH SAFETY
 * ---------------------------------------------------------------------------
 *
 * `vmtetResolvePath()` is the single chokepoint. It validates the element
 * name against Joomla's own lowercase pattern, refuses `..` and null bytes,
 * `realpath()`-resolves the target (or its parent, for a file about to be
 * created) and asserts the canonical result sits inside the canonical template
 * root. A symlinked subfolder pointing at `/etc` therefore fails, which a
 * string-prefix check alone would not catch.
 */
trait VmtetBootTrait
{
	/**
	 * Strings that identify one of our templates in its manifest. Matched
	 * case-insensitively against `<author>`, `<authorUrl>`, `<authorEmail>`
	 * and `<copyright>`.
	 */
	protected const VENDOR_MARKERS = [
		'virtuemarttemplates.net',
		'virtuemarttemplates',
		'energizethemes.com',
		'energizethemes',
		'cybersalt',
	];

	/**
	 * The house `<config>` fieldset spine. Every one of the nine templates
	 * sampled during scoping carried these, and 86 field names were common to
	 * all of them; a Crystal 5.0.2 -> 6.1.3.1 major bump kept 164 of 165 field
	 * names, the single casualty being the fieldset marker `communitysettings`
	 * renamed to `socialicons`. Both spellings are therefore listed.
	 *
	 * Used as a secondary detection signal for a template whose manifest has
	 * been white-labelled and no longer names the vendor.
	 */
	protected const HOUSE_FIELDSETS = [
		'basics',
		'sitename',
		'communitysettings',
		'socialicons',
		'DropDownMenuSettings',
		'customcode',
		'slideshowsettings',
		'themesettings',
	];

	/** How many house fieldsets a white-labelled manifest must show to qualify. */
	protected const HOUSE_FIELDSET_THRESHOLD = 5;

	/** @var array<string, array<string,mixed>|null> */
	private static array $vmtetManifestCache = [];

	/**
	 * Namespace-derived category, prefixed so these tools never collide with
	 * core cs-mcp-for-j's own `templates` category. `Tools\Overrides\...`
	 * becomes "vmtet_overrides".
	 */
	public function getCategory(): string
	{
		$parts = explode('\\', static::class);
		$idx   = array_search('Tools', $parts, true);

		if ($idx === false || !isset($parts[$idx + 1])) {
			return 'vmtet';
		}

		$snake = (string) preg_replace('/([a-z])([A-Z])/', '$1_$2', (string) $parts[$idx + 1]);

		return 'vmtet_' . strtolower($snake);
	}

	// -----------------------------------------------------------------------
	// Access
	// -----------------------------------------------------------------------

	/**
	 * Refuse unless the acting Joomla account could do the same thing in
	 * Joomla's own template manager. MCP for J's Use / Write grant is not
	 * enough on its own.
	 *
	 * Joomla's rules (com_templates, 6.1):
	 *   core.manage on com_templates  every Templates screen (component dispatcher)
	 *   core.edit on com_templates    saving a template style (StyleController via
	 *                                 FormController::allowSave)
	 *   core.admin (site-wide)        the template file browser, file editor and
	 *                                 override tools. TemplateController::allowEdit()
	 *                                 checks authorise('core.admin') with no asset,
	 *                                 and View/Template/HtmlView.php switches anyone
	 *                                 else to the read-only "description" layout.
	 * So 'core.admin' here means Super User, exactly as Joomla treats it.
	 */
	protected function vmtetRequire(User $actor, string ...$actions): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new \RuntimeException('These template tools need a signed-in Joomla account.');
		}

		$labels = [
			'core.manage' => 'Access Administration Interface',
			'core.edit'   => 'Edit',
		];

		foreach (array_merge(['core.manage'], $actions) as $action) {
			if ($action === 'core.admin') {
				if (!$actor->authorise('core.admin')) {
					throw new \RuntimeException(
						'Only a Super User can do this. Joomla itself lets only Super Users browse, read and edit '
						. 'template files and overrides (System → Site Templates); other accounts see the '
						. 'template\'s description only.'
					);
				}

				continue;
			}

			if (!$actor->authorise($action, 'com_templates')) {
				throw new \RuntimeException(
					"You need '" . ($labels[$action] ?? $action) . "' permission (" . $action . ') on Templates '
					. 'to do this. A Super User can grant it in System → Global Configuration → Permissions, or '
					. 'in the Options of System → Site Template Styles.'
				);
			}
		}
	}

	/** True for a Super User, the only account Joomla shows template files to. */
	protected function vmtetCanSeeFiles(User $actor): bool
	{
		return !$actor->guest && (int) $actor->id > 0 && $actor->authorise('core.admin');
	}

	// -----------------------------------------------------------------------
	// Paths and the jail
	// -----------------------------------------------------------------------

	/**
	 * Where VMT and ET templates live. Always `<site>/templates`, never
	 * `media/templates/site/` — see the class docblock.
	 */
	protected function vmtetTemplatesRoot(): string
	{
		return JPATH_SITE . '/templates';
	}

	/**
	 * Validate a template element name.
	 *
	 * Deliberately the same lowercase pattern core cs-mcp-for-j uses
	 * (`TemplateFilePathTrait.php:71`). Every live element observed is
	 * lowercase, but a mixed-case folder is theoretically possible, so this
	 * fails with an explicit message rather than silently finding nothing.
	 */
	protected function vmtetAssertElement(string $element): string
	{
		$element = trim($element);

		if ($element === '' || preg_match('/^[a-z0-9_][a-z0-9._-]*$/', $element) !== 1) {
			throw new \InvalidArgumentException(
				'"' . $element . '" is not a valid template element name. Expected lowercase letters, '
				. 'digits, underscore, hyphen and dot, starting with a letter, digit or underscore — the '
				. 'same pattern Joomla itself uses for template short names. The element is the FOLDER '
				. 'name under templates/, not the <name> in templateDetails.xml: live Avant ships '
				. '<name>Avant</name> from the folder "avant", and ET/Captiva ships <name>captivashop</name>. '
				. 'Run list_vmtet_templates to see the real element names on this site.'
			);
		}

		return $element;
	}

	/** Absolute path to a template folder. Does not assert it exists. */
	protected function vmtetTemplatePath(string $element): string
	{
		return $this->vmtetTemplatesRoot() . '/' . $this->vmtetAssertElement($element);
	}

	/**
	 * Resolve a path inside a template folder, refusing traversal and symlink
	 * escapes. Returns a canonical absolute path.
	 *
	 * An empty relative path resolves to the template root, which is what the
	 * listing tools want. `$allowMissing` lets a write target that does not
	 * exist yet through, in which case the PARENT directory is the thing
	 * canonicalised and containment-checked.
	 */
	protected function vmtetResolvePath(string $element, string $relative, bool $allowMissing = false): string
	{
		$base = $this->vmtetTemplatePath($element);

		if (!is_dir($base)) {
			throw new \InvalidArgumentException(
				'templates/' . $element . ' does not exist on this site. Run list_vmtet_templates to see '
				. 'which VMT/ET templates are actually installed.'
			);
		}

		$realBase = realpath($base);

		if ($realBase === false) {
			throw new \InvalidArgumentException('templates/' . $element . ' could not be canonicalised.');
		}

		$rel = ltrim(str_replace('\\', '/', trim($relative)), '/');

		if ($rel === '') {
			return $realBase;
		}

		// Reject before touching disk. A ".." anywhere, a null byte, or a
		// leading drive/UNC prefix are all refused outright rather than being
		// left to realpath() to sort out.
		if (str_contains($rel, '..') || str_contains($rel, "\0") || preg_match('#^[a-zA-Z]:#', $rel) === 1) {
			throw new \InvalidArgumentException(
				'Path "' . $relative . '" is refused: it contains "..", a null byte or an absolute prefix. '
				. 'Paths must be relative to the template root.'
			);
		}

		$target   = $realBase . \DIRECTORY_SEPARATOR . str_replace('/', \DIRECTORY_SEPARATOR, $rel);
		$resolved = realpath($target);

		if ($resolved === false) {
			if (!$allowMissing) {
				throw new \InvalidArgumentException(
					'templates/' . $element . '/' . $rel . ' does not exist.'
				);
			}

			$parent = realpath(\dirname($target));

			if ($parent === false) {
				throw new \InvalidArgumentException(
					'Parent folder for templates/' . $element . '/' . $rel . ' does not exist.'
				);
			}

			if (!$this->vmtetInsideJail($parent, $realBase)) {
				throw new \InvalidArgumentException(
					'Path "' . $relative . '" resolves outside templates/' . $element . ' — refused.'
				);
			}

			// Recompose from the canonical parent so the returned path is
			// canonical too, not the raw concatenation we started with.
			return $parent . \DIRECTORY_SEPARATOR . basename($target);
		}

		if (!$this->vmtetInsideJail($resolved, $realBase)) {
			throw new \InvalidArgumentException(
				'Path "' . $relative . '" resolves outside templates/' . $element . ' — refused. '
				. 'This is usually a symlink pointing out of the template folder.'
			);
		}

		return $resolved;
	}

	/**
	 * Containment test on two already-canonical paths.
	 *
	 * The trailing separator matters: without it `templates/avant-evil` passes
	 * a naive prefix test against `templates/avant`. Separators are normalised
	 * because on Windows realpath() returns backslashes while the callers here
	 * join with "/".
	 */
	protected function vmtetInsideJail(string $resolved, string $canonicalBase): bool
	{
		$normalise = static fn (string $p): string => rtrim(str_replace('\\', '/', $p), '/');

		$resolved = $normalise($resolved);
		$base     = $normalise($canonicalBase);

		return $resolved === $base || str_starts_with($resolved, $base . '/');
	}

	/**
	 * May a folder walk include this entry? Not when it is a symlink (or sits
	 * under one) that resolves outside the template folder, or the listing and
	 * override tools would report files from elsewhere on the server.
	 */
	protected function vmtetPathInsideTemplate(string $path, string $canonicalBase): bool
	{
		$real = realpath($path);

		return $real !== false && $this->vmtetInsideJail($real, $canonicalBase);
	}

	// -----------------------------------------------------------------------
	// Manifests
	// -----------------------------------------------------------------------

	protected function vmtetManifestPath(string $element): string
	{
		return $this->vmtetTemplatePath($element) . '/templateDetails.xml';
	}

	/**
	 * Parse a template's templateDetails.xml.
	 *
	 * Deliberately does NOT return the `<description>` CDATA — on QStore the
	 * manifest is 130 KB and almost all of it is that block. Use
	 * `vmtetReadDescription()` when you actually want it, and
	 * get_vmtet_changelog to get it as structure.
	 *
	 * @return array<string,mixed>|null null when there is no readable manifest
	 */
	protected function vmtetReadManifest(string $element): ?array
	{
		$element = $this->vmtetAssertElement($element);

		if (\array_key_exists($element, self::$vmtetManifestCache)) {
			return self::$vmtetManifestCache[$element];
		}

		self::$vmtetManifestCache[$element] = null;

		$path = $this->vmtetManifestPath($element);

		if (!is_file($path)) {
			return null;
		}

		$xml = $this->vmtetLoadXml($path);

		if ($xml === null) {
			return null;
		}

		$folders   = [];
		$filenames = [];

		if (isset($xml->files)) {
			foreach ($xml->files->folder as $folder) {
				$folders[] = trim(rtrim(trim((string) $folder), '/'));
			}

			foreach ($xml->files->filename as $filename) {
				$filenames[] = trim((string) $filename);
			}
		}

		$positions = [];

		if (isset($xml->positions->position)) {
			foreach ($xml->positions->position as $position) {
				$positions[] = trim((string) $position);
			}
		}

		$fieldsets  = [];
		$fieldCount = 0;

		if (isset($xml->config->fields)) {
			foreach ($xml->config->fields as $fields) {
				foreach ($fields->fieldset as $fieldset) {
					$fieldsets[]  = trim((string) $fieldset['name']);
					$fieldCount  += \count($fieldset->xpath('.//field') ?: []);
				}
			}
		}

		$version = trim((string) ($xml->version ?? ''));

		$manifest = [
			'element'            => $element,
			'name'               => trim((string) ($xml->name ?? '')),
			'version'            => $version,
			'version_normalised' => $this->vmtetNormaliseVersion($version),
			'creation_date'      => trim((string) ($xml->creationDate ?? '')),
			'author'             => trim((string) ($xml->author ?? '')),
			'author_url'         => trim((string) ($xml->authorUrl ?? '')),
			'author_email'       => trim((string) ($xml->authorEmail ?? '')),
			'copyright'          => trim((string) ($xml->copyright ?? '')),
			'client'             => trim((string) ($xml['client'] ?? '')),
			'declared_folders'   => array_values(array_filter($folders, static fn ($f) => $f !== '')),
			'declared_files'     => array_values(array_filter($filenames, static fn ($f) => $f !== '')),
			'positions'          => $positions,
			'position_count'     => \count($positions),
			'fieldsets'          => array_values(array_filter($fieldsets, static fn ($f) => $f !== '')),
			'field_count'        => $fieldCount,
			'has_media_element'  => isset($xml->media),
			'manifest_path'      => 'templates/' . $element . '/templateDetails.xml',
			'manifest_bytes'     => (int) filesize($path),
			'manifest_modified'  => date('c', (int) filemtime($path)),
		];

		return self::$vmtetManifestCache[$element] = $manifest;
	}

	/** The raw `<description>` CDATA, which carries the inline changelog. */
	protected function vmtetReadDescription(string $element): string
	{
		$path = $this->vmtetManifestPath($element);

		if (!is_file($path)) {
			return '';
		}

		$xml = $this->vmtetLoadXml($path);

		return $xml === null ? '' : (string) ($xml->description ?? '');
	}

	/** Load an XML file with libxml errors trapped rather than emitted. */
	protected function vmtetLoadXml(string $path): ?\SimpleXMLElement
	{
		$previous = libxml_use_internal_errors(true);
		$xml      = @simplexml_load_string((string) @file_get_contents($path));
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return $xml === false ? null : $xml;
	}

	// -----------------------------------------------------------------------
	// Is this one of ours?
	// -----------------------------------------------------------------------

	/**
	 * Vendor detection, returning the evidence rather than just a boolean so a
	 * refusal can explain itself.
	 *
	 * Primary signal is a vendor marker in the manifest's authorship fields.
	 * Secondary signal is the house `<config>` fieldset spine, which covers a
	 * manifest that has been white-labelled for a client but is structurally
	 * still one of ours.
	 *
	 * @return array{is_vendor:bool, brand:string, marker_matches:array<int,string>, house_fieldsets:array<int,string>, basis:string}
	 */
	protected function vmtetVendorSignals(string $element): array
	{
		$manifest = $this->vmtetReadManifest($element);

		if ($manifest === null) {
			return [
				'is_vendor'       => false,
				'brand'           => 'unknown',
				'marker_matches'  => [],
				'house_fieldsets' => [],
				'basis'           => 'no readable templateDetails.xml',
			];
		}

		$haystack = strtolower(implode(' ', [
			$manifest['author'],
			$manifest['author_url'],
			$manifest['author_email'],
			$manifest['copyright'],
		]));

		$matches = [];

		foreach (self::VENDOR_MARKERS as $marker) {
			if (str_contains($haystack, $marker)) {
				$matches[] = $marker;
			}
		}

		$houseFieldsets = array_values(array_intersect(self::HOUSE_FIELDSETS, $manifest['fieldsets']));

		$brand = 'unknown';

		if (str_contains($haystack, 'virtuemarttemplates')) {
			$brand = 'vmt';
		} elseif (str_contains($haystack, 'energizethemes')) {
			$brand = 'et';
		} elseif ($matches !== []) {
			$brand = 'cybersalt';
		} elseif (\count($houseFieldsets) >= self::HOUSE_FIELDSET_THRESHOLD) {
			$brand = 'house-schema';
		}

		if ($matches !== []) {
			$basis = 'manifest authorship names ' . implode(', ', $matches);
		} elseif (\count($houseFieldsets) >= self::HOUSE_FIELDSET_THRESHOLD) {
			$basis = 'manifest carries ' . \count($houseFieldsets) . ' of the house <config> fieldsets ('
				. implode(', ', $houseFieldsets) . ') — treated as a white-labelled build';
		} else {
			$basis = 'no vendor marker and only ' . \count($houseFieldsets) . ' house fieldsets';
		}

		return [
			'is_vendor'       => $matches !== [] || \count($houseFieldsets) >= self::HOUSE_FIELDSET_THRESHOLD,
			'brand'           => $brand,
			'marker_matches'  => $matches,
			'house_fieldsets' => $houseFieldsets,
			'basis'           => $basis,
		];
	}

	protected function vmtetIsVendorTemplate(string $element): bool
	{
		return $this->vmtetVendorSignals($element)['is_vendor'];
	}

	/**
	 * The capability probe that replaces brand-based branching.
	 *
	 * A template is VirtueMart-integrated when it ships a
	 * `html/com_virtuemart/` override tree. That is true of the VMT fleet and
	 * of the ET shop templates (Captiva, EvoStore, ElectraShop and the rest),
	 * and false of plain ET templates like Crystal, whose only override
	 * directory is `mod_menu`.
	 */
	protected function vmtetIsVirtueMartIntegrated(string $element): bool
	{
		return is_dir($this->vmtetTemplatePath($element) . '/html/com_virtuemart');
	}

	/**
	 * Every VMT/ET template folder on this site, element => manifest.
	 *
	 * @return array<string, array<string,mixed>>
	 */
	protected function vmtetScanTemplates(): array
	{
		$root = $this->vmtetTemplatesRoot();
		$out  = [];

		if (!is_dir($root)) {
			return $out;
		}

		foreach ((array) scandir($root) as $entry) {
			if ($entry === '.' || $entry === '..' || !\is_string($entry)) {
				continue;
			}

			if (!is_dir($root . '/' . $entry)) {
				continue;
			}

			// Skip rather than throw on an oddly-named folder: Joomla ships
			// `system` here and a stray upload should not break a listing.
			if (preg_match('/^[a-z0-9_][a-z0-9._-]*$/', $entry) !== 1) {
				continue;
			}

			if (!$this->vmtetIsVendorTemplate($entry)) {
				continue;
			}

			$manifest = $this->vmtetReadManifest($entry);

			if ($manifest !== null) {
				$out[$entry] = $manifest;
			}
		}

		ksort($out);

		return $out;
	}

	// -----------------------------------------------------------------------
	// VirtueMart
	// -----------------------------------------------------------------------

	/** Site-side VirtueMart component root, or null when it is not installed. */
	protected function vmtetVirtueMartBase(): ?string
	{
		$path = JPATH_SITE . '/components/com_virtuemart';

		return is_dir($path) ? $path : null;
	}

	/** VirtueMart's own `<version>`, or null. */
	protected function vmtetVirtueMartVersion(): ?string
	{
		foreach ([
			JPATH_ADMINISTRATOR . '/components/com_virtuemart/virtuemart.xml',
			JPATH_ADMINISTRATOR . '/components/com_virtuemart/com_virtuemart.xml',
		] as $candidate) {
			if (!is_file($candidate)) {
				continue;
			}

			$xml = $this->vmtetLoadXml($candidate);

			if ($xml === null) {
				continue;
			}

			$version = trim((string) ($xml->version ?? ''));

			if ($version !== '') {
				return $version;
			}
		}

		return null;
	}

	// -----------------------------------------------------------------------
	// Database
	// -----------------------------------------------------------------------

	/**
	 * Style rows for a template element.
	 *
	 * `#__template_styles.template` is the element name, which is the reliable
	 * key — see the class docblock. `home` is a varchar in Joomla 4+: '0', '1'
	 * or a language tag for a per-language default, so it is reported as a
	 * string and not cast.
	 *
	 * @return array<int, array<string,mixed>>
	 */
	protected function vmtetStyleRows(string $element): array
	{
		$query = $this->db->getQuery(true)
			->select('*')
			->from($this->db->quoteName('#__template_styles'))
			->where($this->db->quoteName('template') . ' = ' . $this->db->quote($element))
			->where($this->db->quoteName('client_id') . ' = 0')
			->order($this->db->quoteName('id') . ' ASC');

		return $this->db->setQuery($query)->loadAssocList() ?: [];
	}

	/**
	 * The `#__extensions` row for a template, carrying `manifest_cache` —
	 * the version Joomla believes is installed, which desynchronises from
	 * templateDetails.xml whenever files are updated by FTP or rsync without a
	 * proper reinstall. That is exactly how fleet patching is done here, so
	 * the skew is expected rather than exotic.
	 *
	 * @return array<string,mixed>|null
	 */
	protected function vmtetExtensionRow(string $element): ?array
	{
		$query = $this->db->getQuery(true)
			->select('*')
			->from($this->db->quoteName('#__extensions'))
			->where($this->db->quoteName('type') . ' = ' . $this->db->quote('template'))
			->where($this->db->quoteName('element') . ' = ' . $this->db->quote($element))
			->where($this->db->quoteName('client_id') . ' = 0');

		$row = $this->db->setQuery($query)->loadAssoc();

		return $row ?: null;
	}

	/** The version `#__extensions.manifest_cache` claims, or null. */
	protected function vmtetCachedVersion(string $element): ?string
	{
		$row = $this->vmtetExtensionRow($element);

		if ($row === null) {
			return null;
		}

		$cache = json_decode((string) ($row['manifest_cache'] ?? ''), true);

		if (!\is_array($cache)) {
			return null;
		}

		$version = trim((string) ($cache['version'] ?? ''));

		return $version === '' ? null : $version;
	}

	// -----------------------------------------------------------------------
	// Versions
	// -----------------------------------------------------------------------

	/**
	 * Reduce a manifest `<version>` to something version_compare() can use.
	 *
	 * Handles the two legacy shapes observed in the fleet: a `dd.mm.yyyy`
	 * prefix (`07.06.2024 5.0.2`) and a dual Joomla/VirtueMart pair
	 * (`31.10.2023 4.3.4/4.2.0` -> `4.3.4`). Returns null when nothing
	 * numeric can be found.
	 */
	protected function vmtetNormaliseVersion(string $raw): ?string
	{
		$value = trim($raw);

		if ($value === '') {
			return null;
		}

		$value = (string) preg_replace('#^\d{1,2}[./-]\d{1,2}[./-]\d{2,4}\s+#', '', $value);
		$value = trim(explode('/', $value)[0]);

		if (preg_match('/\d+(?:\.\d+)*/', $value, $matches) !== 1) {
			return null;
		}

		return $matches[0];
	}

	// -----------------------------------------------------------------------
	// Refusals and standard notices
	// -----------------------------------------------------------------------

	/**
	 * No VMT or ET template is installed. Every tool leads with this so the
	 * failure is a clear sentence rather than an empty list.
	 */
	protected function vmtetNoTemplatesError(): ToolResult
	{
		return ToolResult::json([
			'ok'         => false,
			'error'      => 'No Cybersalt VMT (VirtueMartTemplates.net) or ET (EnergizeThemes.com) template '
				. 'is installed on this site. This add-on only works on those templates and deliberately '
				. 'refuses to act as a general template file reader or writer.',
			'searched'   => 'templates/*/templateDetails.xml',
			'detected_by' => 'a vendor marker (virtuemarttemplates.net, energizethemes.com, cybersalt) in '
				. 'the manifest <author>, <authorUrl>, <authorEmail> or <copyright>, or at least '
				. self::HOUSE_FIELDSET_THRESHOLD . ' of the house <config> fieldsets for a white-labelled '
				. 'build.',
			'resolution' => 'Install a VMT or ET template, or use core cs-mcp-for-j\'s list_template_styles '
				. 'and get_template_style for ordinary Joomla templates.',
		], true);
	}

	/**
	 * Refuse a named element that is not one of ours. Staying in this lane is
	 * what stops the add-on being a general filesystem escape, given that it
	 * reads and writes `.php`.
	 */
	protected function vmtetRequireVendorTemplate(string $element): ?ToolResult
	{
		if (!is_dir($this->vmtetTemplatePath($element))) {
			return ToolResult::json([
				'ok'         => false,
				'error'      => 'templates/' . $element . ' does not exist on this site.',
				'resolution' => 'Run list_vmtet_templates for the element names actually installed. The '
					. 'element is the folder name, not the manifest <name> — live Avant ships '
					. '<name>Avant</name> from the folder "avant".',
			], true);
		}

		$signals = $this->vmtetVendorSignals($element);

		if ($signals['is_vendor']) {
			return null;
		}

		return ToolResult::json([
			'ok'       => false,
			'error'    => 'templates/' . $element . ' is not a Cybersalt VMT or ET template, so this tool '
				. 'will not touch it.',
			'basis'    => $signals['basis'],
			'why'      => 'These tools read and write .php inside a template folder. Scoping them to our '
				. 'own templates is what keeps that from being a general filesystem capability. This is a '
				. 'deliberate limit, not a bug.',
			'resolution' => 'Use core cs-mcp-for-j\'s read_template_file / write_template_file for ordinary '
				. 'Joomla templates — bearing in mind those only reach media/templates/, so they will not '
				. 'help with any legacy-path template either.',
		], true);
	}

	/**
	 * The honest note about why this add-on ships its own file tools.
	 *
	 * Included in the file and override tool responses so a caller comparing
	 * this against core is told plainly that the overlap is a core gap, not a
	 * feature.
	 *
	 * @return array<string,string>
	 */
	protected function vmtetCoreGapNotice(): array
	{
		return [
			'why_this_tool_exists' => 'core cs-mcp-for-j\'s list_template_files, read_template_file and '
				. 'write_template_file all resolve under JPATH_ROOT/media/templates/<client>/<template>/ '
				. '(TemplateFilePathTrait.php:161-165) and cannot see a legacy-path template at all. '
				. 'write_template_file additionally denylists .php (TemplateFilePathTrait.php:151-158), '
				. 'and every VirtueMart override in a VMT template is .php.',
			'honest_assessment'    => 'That path limitation is a gap in cs-mcp-for-j core and ideally gets '
				. 'fixed there rather than worked around here. The lasting value of this add-on is the '
				. 'override drift detection, not the path workaround.',
		];
	}

	/** Truncate a blob for listing output while reporting its real length. */
	protected function vmtetPreview(?string $value, int $max = 400): array
	{
		$value = (string) $value;
		$bytes = \strlen($value);

		return [
			'bytes'     => $bytes,
			'truncated' => $bytes > $max,
			'preview'   => $bytes > $max ? substr($value, 0, $max) . '…' : $value,
		];
	}
}
