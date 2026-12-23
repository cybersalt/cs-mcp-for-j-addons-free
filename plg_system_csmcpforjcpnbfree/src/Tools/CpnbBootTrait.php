<?php
/**
 * @package     MCP for Cookies Policy Notification Bar
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcpnbfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Filter\InputFilter;

/**
 * Shared orientation, edition gate and settings I/O for every Cookies Policy
 * Notification Bar (CPNB) tool.
 *
 * Built against CPNB 5.1.2 (Pro package, 2026-10-07) on Joomla 6.2.0.
 *
 * ---------------------------------------------------------------------------
 * WHERE THE SETTINGS LIVE (5.x)
 * ---------------------------------------------------------------------------
 *
 * Every setting is one JSON blob: `#__extensions.params` of the SYSTEM plugin
 * `plg_system_cookiespolicynotificationbar`. 5.x moved the editor out of the
 * plugin's Options page into a React dashboard (`com_cookiespolicynotificationbar`),
 * but the storage did not move. The dashboard talks to `plg_ajax_cookiespolicynotificationbar`,
 * whose `Web357\CookiesPolicyNotificationBarApi\Model\SettingsModel` is the only
 * writer. The legacy Options page refuses to save
 * (`PLG_SYSTEM_CPNB_LEGACY_PAGE_SAVE_BLOCKED`).
 *
 * We write through that same `SettingsModel::saveFromApiArray()` so the vendor's
 * own validation rules and cache purge (page cache, every cache group, and JCH
 * Optimize's page cache) apply. Two things about it shape how we call it:
 *
 *   1. IT MERGES, IT DOES NOT TRUNCATE. `array_replace($current, $incoming)`
 *      at the top level. Unlike Events Booking or Membership Pro there is no
 *      truncate-and-reinsert, so a partial payload is safe — EXCEPT that a
 *      subform key (categories, cookie declarations, blocking rules) is
 *      replaced WHOLE. Every subform tool here therefore reads the full list,
 *      edits one row and writes the full list back.
 *
 *   2. ITS "CURRENT" PARAMS COME FROM PluginHelper::getPlugin(), WHICH ONLY
 *      RETURNS ENABLED PLUGINS. With the system plugin disabled the model
 *      starts from `[]` and a one-key save WIPES THE ENTIRE CONFIGURATION —
 *      every text, colour and category — down to that one key. We never let
 *      the model read its own params: cpnbModel() builds the instance without
 *      its constructor and injects the params we read straight from the
 *      database. (PluginHelper's per-request cache would also make it stale.)
 *
 * The model also SILENTLY DROPS keys it has no validation rule for
 * (`array_intersect_key`). cpnbSave() refuses unknown keys up front instead, so
 * a typo is an error rather than a success that changed nothing.
 *
 * ---------------------------------------------------------------------------
 * EDITION — HOW WEB357 TELLS FREE FROM PRO
 * ---------------------------------------------------------------------------
 *
 * Web357 builds Free and Pro from one source with a preprocessor: Pro-only code
 * is STRIPPED from the free build rather than branched at runtime. The tells
 * that survive into an installed site are:
 *
 *   - `<variant>pro</variant>` / `<variant>free</variant>` in each manifest;
 *   - `ExtensionVersionModel::isProVersion()`, whose body is literally
 *     `return true;` in the Pro build (blank lines either side mark where the
 *     preprocessor cut). The dashboard reads that flag.
 *
 * cpnbEdition() reads both — the manifest from disk and the method through
 * reflection (it is private and side-effect free) — and reports any
 * disagreement. Pro-only capabilities are, per Web357's own documentation
 * (docs.web357.com, CPNB intro): "cookie blocking, consent logs, GeoIP
 * targeting, multilingual texts, and import/export". This add-on refuses to
 * WRITE the settings behind those on a free build, even though the JSON blob
 * would accept them — the weakness of a paywall is not permission to walk
 * through it. Dedicated tools for those capabilities ship in the Pro add-on
 * (csmcpforjcpnbpro), which additionally requires the vendor's Pro build.
 */
trait CpnbBootTrait
{
	/** The consent cookie the front end writes: URL-encoded JSON `{"v":{"<category_id>":0|1,...},"exp":"..."}`. */
	private static string $cpnbConsentCookie = 'cpnb_cookiesSettings';

	/** Subform (repeatable) settings — each is replaced whole by the vendor's merge. */
	private static array $cpnbSubformKeys = [
		'buttons_ordering_group',
		'cookie_categories_group',
		'cookie_descriptions_group',
		'block_cookies_group',
		'block_scripts_by_url_group',
		'block_elements_group',
	];

	/**
	 * Settings behind the capabilities Web357 documents as Pro-only. Keyed by
	 * capability so a refusal can name it in Web357's own vocabulary.
	 */
	private static array $cpnbProKeyFamilies = [
		'cookie blocking' => [
			'blockCookies', 'allowSessionCookies', 'force_allow_cookies', 'disableReCAPTCHACookies',
			'block_cookies_group', 'block_scripts_by_url_group', 'block_elements_group',
		],
		'consent logs' => [
			'store_acceptance_logs_into_db', 'store_ip_address_into_db',
		],
		'GeoIP targeting' => [
			'enableGeoIP2Webservice', 'include_continents', 'exclude_continents', 'include_countries', 'exclude_countries',
		],
	];

	private static ?array $cpnbRulesCache = null;

	private static ?array $cpnbExpandedCache = null;

	/** Raw code output on every page: Super Users only (the same bar as core's set_plugin_params). */
	private static array $cpnbSuperUserKeys = ['custom_js', 'custom_css'];

	/**
	 * Per-language settings that may hold HTML. They go through Joomla's Text
	 * Filters. Every other per-language text is a label: CPNB's script puts
	 * labels into aria-label="…" and button markup, so they are plain text.
	 */
	private static array $cpnbLocalizedHtml = [
		'header_message', 'custom_text',
		'shortcode_text_before_accept_or_decline', 'shortcode_text_after_accept', 'shortcode_text_after_decline',
	];

	/**
	 * Per-language texts CPNB's script runs through decodeURI() before writing
	 * them into the page, so "%3C" would become "<" there (and a lone "%"
	 * throws, which hides the bar). These may not contain "%".
	 */
	private static array $cpnbDecodedTexts = [
		'header_message', 'button_text', 'decline_btn_text', 'cancel_btn_text', 'settings_btn_text', 'button_more_text',
		'allow_cookies_confirmation_alert_txt', 'delete_cookies_confirmation_alert_txt',
	];

	/**
	 * Per-language settings that are switches, choices or numbers rather than
	 * text.
	 */
	private static array $cpnbLocalizedChoices = [
		'ok_btn'               => ['0', '1'],
		'decline_btn'          => ['0', '1'],
		'cancel_btn'           => ['0', '1'],
		'settings_btn'         => ['0', '1'],
		'more_info_btn'        => ['0', '1'],
		'more_info_btn_type'   => ['link', 'menu_item', 'custom_text'],
		'link_target'          => ['_self', '_blank', 'popup'],
	];

	/** Per-language settings that are numbers (pixels, a menu item id). */
	private static array $cpnbLocalizedNumbers = ['popup_width', 'popup_height', 'cpnb_modal_menu_item'];

	/** Per-language settings that are links. */
	private static array $cpnbLocalizedLinks = ['button_more_link'];

	/**
	 * Free-text settings CPNB's own rules accept as any text, but which end up
	 * in page markup, CSS or a regular expression. Each must match its pattern.
	 */
	private static array $cpnbTextPatterns = [
		'height'                              => ['/^(|auto|\d{1,4}(\.\d{1,2})?(px|%|em|rem|vh|vw)?)$/', 'auto, or a size like 120px, 10% or 8em'],
		// The consent cookie names: CPNB's script runs the accept cookie's name through decodeURI() into an attribute.
		'cookie_name'                         => ['/^[A-Za-z0-9_.-]{1,100}$/', 'a cookie name (letters, digits, . - and _)'],
		'cookie_name_declined'                => ['/^[A-Za-z0-9_.-]{1,100}$/', 'a cookie name (letters, digits, . - and _)'],
		'cookie_name_cancelled'               => ['/^[A-Za-z0-9_.-]{1,100}$/', 'a cookie name (letters, digits, . - and _)'],
		'modalHashLink'                       => ['/^#?[A-Za-z0-9_-]{1,100}$/', 'letters, digits, - and _ (e.g. cookies)'],
		'shortcode_tag'                       => ['/^[A-Za-z0-9_-]{1,50}$/', 'letters, digits, - and _ (e.g. cookiesinfo)'],
		'modalFloatButtonIconFontAwesomeName' => ['/^[A-Za-z0-9 _:-]{0,100}$/', 'Font Awesome classes like "fas fa-cookie-bite"'],
		'modalFloatButtonIconUikitName'       => ['/^[A-Za-z0-9_-]{0,100}$/', 'a UIkit icon name like cog'],
		'hide_cookies_from_table'             => ['/^[^<>"\'`\\\\]{0,5000}$/', 'cookie names, without < > quotes or backslashes'],
		// PRO: cookie names or patterns kept when blocking, so backslashes (regular expressions) are allowed.
		'force_allow_cookies'                 => ['/^[^<>"\'`]{0,5000}$/', 'cookie names or patterns, without < > or quotes'],
	];

	/** Settings that are a link or an image path. */
	private static array $cpnbLinkKeys = ['modalFloatButtonIconSrc'];

	/** Longest single text value accepted. */
	private static int $cpnbMaxValueChars = 20000;

	/** Largest settings JSON we write: #__extensions.params is a TEXT column (65,535 bytes). */
	private static int $cpnbMaxBlobBytes = 60000;

	/** Fields Joomla's Text Filters changed in this call (reported back). */
	private array $cpnbFiltered = [];

	// -----------------------------------------------------------------------
	// Presence and identity
	// -----------------------------------------------------------------------

	public function getCategory(): string
	{
		return 'cpnb';
	}

	protected function cpnbSystemPluginDir(): string
	{
		return JPATH_PLUGINS . '/system/cookiespolicynotificationbar';
	}

	protected function cpnbApiDir(): string
	{
		return JPATH_PLUGINS . '/ajax/cookiespolicynotificationbar/api';
	}

	/**
	 * The `#__extensions` row of one CPNB package member, or null.
	 *
	 * @return array{extension_id:int,enabled:bool,access:int,params:string,version:string,element:string,folder:string}|null
	 */
	protected function cpnbExtensionRow(string $type, string $element, string $folder = ''): ?array
	{
		$db    = $this->db;
		$query = $db->getQuery(true)
			->select($db->quoteName(['extension_id', 'enabled', 'access', 'params', 'manifest_cache', 'element', 'folder']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type))
			->where($db->quoteName('element') . ' = ' . $db->quote($element));

		if ($type === 'plugin') {
			$query->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
		}

		$row = $db->setQuery($query)->loadAssoc();

		if (!$row) {
			return null;
		}

		$manifest = json_decode((string) $row['manifest_cache'], true);

		return [
			'extension_id' => (int) $row['extension_id'],
			'enabled'      => (int) $row['enabled'] === 1,
			'access'       => (int) $row['access'],
			'params'       => (string) $row['params'],
			'version'      => \is_array($manifest) ? (string) ($manifest['version'] ?? '') : '',
			'element'      => (string) $row['element'],
			'folder'       => (string) $row['folder'],
		];
	}

	protected function cpnbInstalled(): bool
	{
		return $this->cpnbExtensionRow('plugin', 'cookiespolicynotificationbar', 'system') !== null
			&& is_file($this->cpnbApiDir() . '/Model/SettingsModel.php');
	}

	protected function cpnbNotInstalledError(): ToolResult
	{
		$hasSystem = $this->cpnbExtensionRow('plugin', 'cookiespolicynotificationbar', 'system') !== null;

		return ToolResult::json([
			'ok'    => false,
			'error' => $hasSystem
				? 'Cookies Policy Notification Bar is installed but its settings API '
					. '(plugins/ajax/cookiespolicynotificationbar/api) is missing. These tools need CPNB 5.x, which '
					. 'moved the settings editor into that API; CPNB 4.x and older kept settings in the plugin '
					. 'Options page and are not supported.'
				: 'Cookies Policy Notification Bar (Web357) is not installed on this site. Expected the system '
					. 'plugin plg_system_cookiespolicynotificationbar and the ajax plugin that carries its settings API.',
			'note'  => 'Web357 sells CPNB at https://www.web357.com/cookies-policy-notification-bar-joomla-plugin.',
		], true);
	}

	protected function cpnbVersion(): ?string
	{
		$row = $this->cpnbExtensionRow('plugin', 'cookiespolicynotificationbar', 'system');

		return $row !== null && $row['version'] !== '' ? $row['version'] : null;
	}

	/**
	 * The vendor's edition, read the vendor's own two ways.
	 *
	 * @return array{is_pro:bool,manifest_variant:?string,api_is_pro_flag:?bool,agree:bool,note:string}
	 */
	protected function cpnbEdition(): array
	{
		$variant = null;
		$xml     = $this->cpnbSystemPluginDir() . '/cookiespolicynotificationbar.xml';

		if (is_file($xml)) {
			$raw = (string) @file_get_contents($xml);

			if (preg_match('#<variant>\s*([a-z]+)\s*</variant>#i', $raw, $m) === 1) {
				$variant = strtolower($m[1]);
			}
		}

		$flag = null;

		try {
			$this->cpnbLoadApi();
			$class = '\\Web357\\CookiesPolicyNotificationBarApi\\Model\\ExtensionVersionModel';

			if (class_exists($class) && method_exists($class, 'isProVersion')) {
				$ref    = new \ReflectionClass($class);
				// Reflection reaches private members without setAccessible() since PHP 8.1.
				$flag = (bool) $ref->getMethod('isProVersion')->invoke($ref->newInstanceWithoutConstructor());
			}
		} catch (\Throwable $e) {
			$flag = null;
		}

		// The runtime flag is what the vendor's own dashboard trusts; the
		// manifest is the fallback when the API cannot be loaded.
		$isPro = $flag ?? ($variant === 'pro');
		$agree = $flag === null || $variant === null || ($flag === ($variant === 'pro'));

		return [
			'is_pro'           => $isPro,
			'manifest_variant' => $variant,
			'api_is_pro_flag'  => $flag,
			'agree'            => $agree,
			'note'             => 'Web357 strips Pro-only code from the free build at packaging time. Both signals '
				. 'come from the installed vendor files: <variant> in plugins/system/cookiespolicynotificationbar/'
				. 'cookiespolicynotificationbar.xml, and ExtensionVersionModel::isProVersion() — the flag CPNB\'s '
				. 'own dashboard uses.',
		];
	}

	protected function cpnbIsPro(): bool
	{
		return $this->cpnbEdition()['is_pro'];
	}

	/**
	 * Re-implements the vendor's own gate. The settings API requires
	 * `core.manage` on com_cookiespolicynotificationbar
	 * (`CookiePolicyNotificationBarRequestHandler::hasAccess()`); log deletion
	 * requires `core.delete`, log export `core.admin` (`LogsApiController`).
	 *
	 * Every tool needs core.manage. Writes also need the Joomla action that
	 * matches them: core.create or core.edit for categories, declarations and
	 * texts, core.admin for the site-wide settings. CPNB's settings API itself
	 * is looser (core.manage alone may save), so this uses the stricter Joomla
	 * meaning of each action, as the other MCP add-ons do. A Super User passes
	 * everything.
	 *
	 * CPNB's access.xml declares only core.admin, core.manage and core.delete,
	 * and its core.delete means "Delete consent logs". So Create and Edit come
	 * from Global Configuration for CPNB, and removing a category or a cookie
	 * declaration needs Edit (it changes the list), never the consent-log
	 * permission.
	 */
	protected function cpnbRequireAccess(User $actor, string ...$actions): void
	{
		$labels = [
			'core.manage' => 'Access Administration Interface',
			'core.create' => 'Create',
			'core.edit'   => 'Edit',
			'core.delete' => 'Delete',
			'core.admin'  => 'Configure ACL & Options',
		];

		foreach (array_unique(array_merge(['core.manage'], $actions)) as $action) {
			if ($actor->guest || !$actor->authorise($action, 'com_cookiespolicynotificationbar')) {
				throw new \RuntimeException(
					'You need the \'' . ($labels[$action] ?? $action) . '\' permission (' . $action . ') on '
					. 'Cookies Policy Notification Bar to do this. MCP for J never lets the AI do more than the '
					. 'Joomla account could do in the extension itself. A Super User can grant it in System → '
					. 'Global Configuration → Permissions, or in the component\'s Options.'
				);
			}
		}
	}

	protected function cpnbLoadApi(): void
	{
		$loader = $this->cpnbApiDir() . '/apiclassloader.php';

		if (!class_exists('\\Web357\\CookiesPolicyNotificationBarApi\\Model\\SettingsModel', false)) {
			if (!is_file($loader)) {
				throw new \RuntimeException('CPNB settings API not found at [site root]/' . ltrim(substr($loader, \strlen(JPATH_ROOT)), '/') . '.');
			}

			require_once $loader;
		}
	}

	// -----------------------------------------------------------------------
	// Settings I/O
	// -----------------------------------------------------------------------

	/** The stored params, read straight from the database (never via PluginHelper's cache). */
	protected function cpnbStoredParams(): array
	{
		$row = $this->cpnbExtensionRow('plugin', 'cookiespolicynotificationbar', 'system');

		return $row === null ? [] : $this->cpnbDecodeParams($row['params']);
	}

	/**
	 * A vendor SettingsModel holding exactly $params, built without running its
	 * constructor (which would read PluginHelper — see the class docblock).
	 */
	protected function cpnbModel(?array $params = null): object
	{
		$this->cpnbLoadApi();

		$class = '\\Web357\\CookiesPolicyNotificationBarApi\\Model\\SettingsModel';
		$ref   = new \ReflectionClass($class);
		$model = $ref->newInstanceWithoutConstructor();
		$ref->getProperty('params')->setValue($model, $params ?? $this->cpnbStoredParams());

		return $model;
	}

	/** Stored params merged over the vendor's bundled defaults, exactly as the dashboard shows them. */
	protected function cpnbEffective(): array
	{
		return $this->cpnbModel()->toApiArray();
	}

	/** Call one of the vendor model's private helpers. */
	protected function cpnbModelCall(object $model, string $method, array $args = []): mixed
	{
		return (new \ReflectionMethod($model, $method))->invokeArgs($model, $args);
	}

	/** The vendor's validation rules (base keys; localized keys carry 'localized' => true). */
	protected function cpnbRules(): array
	{
		if (self::$cpnbRulesCache === null) {
			self::$cpnbRulesCache = (array) $this->cpnbModelCall($this->cpnbModel([]), 'getValidationRules');
		}

		return self::$cpnbRulesCache;
	}

	/** Rules expanded to the concrete per-language keys the vendor will accept right now. */
	protected function cpnbExpandedRules(): array
	{
		// Once per request: cpnbVet() asks for each key, inside the locked save.
		return self::$cpnbExpandedCache ??= (array) $this->cpnbModelCall(
			$this->cpnbModel([]),
			'expandLocalizedValidationRules',
			[$this->cpnbRules(), $this->cpnbActiveLanguageTags()]
		);
	}

	/** @return string[] Language tags in the vendor's underscore form (en_GB), site default first. */
	protected function cpnbActiveLanguageTags(): array
	{
		$this->cpnbLoadApi();
		$model = new \Web357\CookiesPolicyNotificationBarApi\Model\ActiveLanguagesModel();

		return array_values(array_filter(
			array_column($model->toApiArray(), 'tag'),
			static fn ($t): bool => \is_string($t) && $t !== ''
		));
	}

	/** The site's default front-end language in the vendor's underscore form. */
	protected function cpnbDefaultLanguageTag(): string
	{
		$tag = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');

		return str_replace('-', '_', $tag !== '' ? $tag : 'en-GB');
	}

	/**
	 * Refuse arguments the tool's schema doesn't declare, so a misspelt one is
	 * an error rather than ignored. Kept here rather than calling MCP for J's
	 * refuseUnknownArguments(), which needs 2.12.0+ and before 2.17.0 failed on
	 * tools that take no arguments.
	 */
	protected function cpnbRefuseUnknownArguments(array $arguments): void
	{
		$unknown = array_diff(array_keys($arguments), array_keys((array) ($this->getInputSchema()['properties'] ?? [])));

		if ($unknown !== []) {
			throw new \InvalidArgumentException(
				($this->getRequiredPermission() === 'write' ? 'Nothing was saved. ' : '') . $this->getName()
				. ' has no argument named ' . implode(', ', $unknown) . '.'
			);
		}
	}

	/** An optional text argument; anything but text is refused rather than read as "Array". */
	protected function cpnbStringArg(array $arguments, string $name): string
	{
		$value = $arguments[$name] ?? '';

		if (!\is_string($value) && !\is_int($value)) {
			throw new \InvalidArgumentException($name . ' must be text.');
		}

		return trim((string) $value);
	}

	/** An optional list-of-names argument. */
	protected function cpnbStringListArg(array $arguments, string $name): array
	{
		$value = $arguments[$name] ?? [];

		if (\is_string($value)) {
			$value = [$value];
		}

		if (!\is_array($value)) {
			throw new \InvalidArgumentException($name . ' must be a list of names.');
		}

		foreach ($value as $item) {
			if (!\is_string($item)) {
				throw new \InvalidArgumentException($name . ' must be a list of names (text).');
			}
		}

		return array_values($value);
	}

	/** A caller's language tag (en-GB, en_gb, EN-gb …) in the vendor's form (en_GB), or '' for none. */
	protected function cpnbNormaliseTag(mixed $tag): string
	{
		$tag = trim((string) $tag);

		if ($tag === '') {
			return '';
		}

		if (preg_match('/^([A-Za-z]{2,3})[-_]([A-Za-z]{2})$/', $tag, $m) !== 1) {
			throw new \InvalidArgumentException('language must be a tag like en-GB. Nothing was read or written.');
		}

		return strtolower($m[1]) . '_' . strtoupper($m[2]);
	}

	/** A strict yes/no argument: true/false, 1/0, "1"/"0", "true"/"false". Anything else is refused. */
	protected function cpnbBool(string $name, mixed $value): bool
	{
		if (\is_bool($value)) {
			return $value;
		}

		$text = strtolower(trim((string) (\is_scalar($value) ? $value : '')));

		if (\in_array($text, ['1', 'true'], true)) {
			return true;
		}

		if (\in_array($text, ['0', 'false'], true)) {
			return false;
		}

		throw new \InvalidArgumentException($name . ' must be true or false. Nothing was written.');
	}

	/** Base names of the localized (per-language) text settings. */
	protected function cpnbLocalizedBaseKeys(): array
	{
		$out = [];

		foreach ($this->cpnbRules() as $key => $rule) {
			if (!empty($rule['localized'])) {
				$out[] = (string) $key;
			}
		}

		return $out;
	}

	/** Which documented Pro capability a settings key belongs to, or null if it is a base setting. */
	protected function cpnbProFamily(string $key): ?string
	{
		foreach (self::$cpnbProKeyFamilies as $family => $keys) {
			if (\in_array($key, $keys, true)) {
				return $family;
			}
		}

		return null;
	}

	protected function cpnbProRequiredError(string $capability, array $extra = []): ToolResult
	{
		return ToolResult::json([
			'ok'      => false,
			'error'   => 'This changes ' . $capability . ', which Web357 sells as part of Cookies Policy Notification '
				. 'Bar PRO. This site runs the free build, so it is refused rather than written straight into the '
				. 'settings JSON — that would be walking around the vendor\'s paywall.',
			'edition' => $this->cpnbEdition(),
			'upgrade' => 'https://www.web357.com/cookies-policy-notification-bar-joomla-plugin/pricing',
		] + $extra, true);
	}

	/**
	 * Normalise a scalar to the string form the dashboard sends (the plugin
	 * compares several of these as strings).
	 */
	protected function cpnbStringify(mixed $value): mixed
	{
		if (\is_bool($value)) {
			return $value ? '1' : '0';
		}

		if (\is_int($value) || \is_float($value)) {
			return (string) $value;
		}

		if (\is_array($value)) {
			$out = [];

			foreach ($value as $k => $v) {
				$out[$k] = $this->cpnbStringify($v);
			}

			return $out;
		}

		return $value;
	}

	/**
	 * Save a set of settings through the vendor model and prove what changed.
	 *
	 * - Unknown keys are refused (the vendor would silently drop them).
	 * - Pro-only keys are refused on the free build.
	 * - Every value is checked by cpnbVet(): text visitors see goes through the
	 *   acting user's Joomla Text Filters, links must be http(s) or on this
	 *   site, free-text keys that reach markup must match their pattern, and
	 *   custom JS/CSS needs a Super User.
	 * - The settings row is locked for the save and, when $basedOn is given,
	 *   must still be the version the caller read (a fingerprint from
	 *   cpnbFingerprint()), so two overlapping saves cannot lose a change.
	 * - After the save the row is re-read from the database: every requested key
	 *   must hold the requested value, and any OTHER key that moved is reported.
	 *
	 * @param array<string,mixed> $changes
	 *
	 * @return array<string,mixed>
	 */
	protected function cpnbSave(array $changes, User $actor, ?string $basedOn = null): array
	{
		if ($changes === []) {
			throw new \InvalidArgumentException('Nothing to save.');
		}

		$rules   = $this->cpnbExpandedRules();
		$unknown = array_values(array_diff(array_keys($changes), array_keys($rules)));

		if ($unknown !== []) {
			throw new \InvalidArgumentException(
				'Unknown CPNB setting(s): ' . implode(', ', $unknown) . '. CPNB\'s settings API silently ignores '
				. 'keys it has no rule for, so these are refused rather than reported as saved. Localized text keys '
				. 'are only accepted for the site\'s active languages (' . implode(', ', $this->cpnbActiveLanguageTags())
				. ').'
			);
		}

		if (!$this->cpnbIsPro()) {
			foreach (array_keys($changes) as $key) {
				$family = $this->cpnbProFamily((string) $key);

				if ($family !== null) {
					throw new CpnbProRequiredException($family, (string) $key);
				}
			}
		}

		$changes            = $this->cpnbStringify($changes);
		$this->cpnbFiltered = [];

		// The vendor model writes through this same connection, so the row lock
		// below covers its UPDATE. Savepoints keep a caller's own transaction
		// intact. The lock makes two saves through these tools safe (with the
		// fingerprint for list changes). It is held through the vendor's cache
		// purge, which runs inside saveFromApiArray(). CPNB's own dashboard takes
		// no lock: it reads at the start of its request and writes the whole
		// settings back, so a dashboard save that started earlier can still
		// overwrite a change made here, as it can overwrite one made in another
		// dashboard tab.
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$db->transactionStart(true);

		try {
			$raw    = $this->cpnbLockedParams($db);
			$before = $this->cpnbDecodeParams($raw);

			if ($basedOn !== null && md5($raw) !== $basedOn) {
				throw new \RuntimeException(
					'The CPNB settings changed while this call was running (another save from MCP or the CPNB '
					. 'dashboard). Nothing was written. Read them again and retry.'
				);
			}

			foreach ($changes as $key => $value) {
				$changes[$key] = $this->cpnbVet((string) $key, $value, $before, $actor);
			}

			// Refused when the result can't be stored (near 65,535 bytes), or when it
			// passes the safety margin and grows: a site already past the margin
			// (many languages) can still delete and shorten things.
			$size = \strlen((string) json_encode(array_replace($before, $changes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
			$old  = \strlen($raw);

			if ($size > 65535 || ($size > self::$cpnbMaxBlobBytes && $size > $old)) {
				throw new \InvalidArgumentException(
					'These settings would make CPNB\'s stored configuration ' . $size . ' bytes. Joomla keeps it in one '
					. 'database field that holds 65,535 bytes, and a longer value can be cut off, which loses every CPNB '
					. 'setting. Nothing was written; shorten the texts.'
				);
			}

			try {
				$this->cpnbModel($before)->saveFromApiArray($changes);
			} catch (\InvalidArgumentException $e) {
				$field = method_exists($e, 'getField') ? $e->getField() : '';

				throw new \InvalidArgumentException(
					'CPNB rejected the value' . ($field !== '' ? ' for "' . $field . '"' : '') . ': ' . $e->getMessage()
				);
			}

			$db->transactionCommit(true);
		} catch (\Throwable $e) {
			$db->transactionRollback(true);

			throw $e;
		}

		$after    = $this->cpnbStoredParams();
		$verified = [];
		$failed   = [];

		foreach ($changes as $key => $value) {
			$stored = $after[$key] ?? null;

			if (json_encode($stored) === json_encode($value)) {
				$verified[] = $key;
			} else {
				$failed[$key] = ['requested' => $value, 'stored' => $stored];
			}
		}

		$collateral = [];

		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
			if (\array_key_exists($key, $changes)) {
				continue;
			}

			if (json_encode($before[$key] ?? null) !== json_encode($after[$key] ?? null)) {
				$collateral[] = $key;
			}
		}

		if ($failed !== []) {
			throw new \RuntimeException(
				'The save WAS written, but the database does not hold the requested value for: '
				. json_encode($failed, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
				. '. Do not repeat the call blindly: read the settings again (get_cpnb_config, get_cpnb_texts or the '
				. 'list tools) to see what is stored now.'
			);
		}

		$changed = [];

		foreach (array_keys($changes) as $key) {
			if (json_encode($before[$key] ?? null) !== json_encode($after[$key] ?? null)) {
				$changed[] = $key;
			}
		}

		$out = [
			'saved_keys'        => array_keys($changes),
			'actually_changed'  => $changed,
			'verified_in_db'    => $verified,
			'other_keys_moved'  => $collateral,
			'cache'             => 'CPNB purged Joomla\'s page cache and every cache group (and JCH Optimize\'s page cache when present) as part of the save.',
		];

		if ($this->cpnbFiltered !== []) {
			$out['text_filter_changed'] = [
				'fields' => array_values(array_unique($this->cpnbFiltered)),
				'note'   => 'Joomla\'s Text Filters for this account changed these values before they were stored (System -> Global Configuration -> Text Filters).',
			];
			$this->cpnbFiltered = [];
		}

		return $out;
	}

	/** A fingerprint of the stored settings, for cpnbSave()'s $basedOn. Take it before reading. */
	protected function cpnbFingerprint(): string
	{
		$row = $this->cpnbExtensionRow('plugin', 'cookiespolicynotificationbar', 'system');

		return md5($row['params'] ?? '');
	}

	/** The settings JSON, read with a row lock inside the caller's transaction. */
	private function cpnbLockedParams(DatabaseInterface $db): string
	{
		$query = $db->getQuery(true)
			->select($db->quoteName('params'))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
			->where($db->quoteName('element') . ' = ' . $db->quote('cookiespolicynotificationbar'))
			->where($db->quoteName('folder') . ' = ' . $db->quote('system'));

		return (string) $db->setQuery((string) $query . ' FOR UPDATE')->loadResult();
	}

	private function cpnbDecodeParams(string $raw): array
	{
		if (trim($raw) === '') {
			return [];
		}

		$decoded = json_decode($raw, true);

		if (!\is_array($decoded)) {
			throw new \RuntimeException(
				'The stored CPNB settings are not valid JSON. Refusing to read or write them; restore from a backup '
				. 'or re-save from the CPNB dashboard.'
			);
		}

		return $decoded;
	}

	// -----------------------------------------------------------------------
	// Value checks
	// -----------------------------------------------------------------------

	/**
	 * Check and clean one setting before it is saved. CPNB's own rules type
	 * most of these as free text, but they reach visitors' pages: messages and
	 * labels go into the bar's HTML, links into href, class names and sizes
	 * into attributes and CSS, the shortcode tag into a regular expression.
	 */
	protected function cpnbVet(string $key, mixed $value, array $stored, User $actor): mixed
	{
		if (\in_array($key, self::$cpnbSuperUserKeys, true)) {
			if (!$actor->authorise('core.admin')) {
				throw new \RuntimeException(
					'"' . $key . '" is output as code on every page of the site, so only a Super User may change it. '
					. 'Nothing was written.'
				);
			}

			return $this->cpnbVetLength($key, $value);
		}

		if (\in_array($key, self::$cpnbSubformKeys, true)) {
			return $this->cpnbVetRows($key, $value, $stored, $actor);
		}

		$base = $this->cpnbLocalizedBase($key);

		if ($base !== null) {
			$result = $this->cpnbVetLocalized($key, $base, $value);

			// Checked on the value that will be stored (and with its entities
			// decoded): "&percnt;3C" turns into "%3C" on the way, which CPNB's
			// decodeURI() would turn into "<".
			if (\in_array($base, self::$cpnbDecodedTexts, true) && \is_string($result)
				&& ($problem = $this->cpnbDecodeUriProblem($this->cpnbDecodeEntities($result))) !== null) {
				throw new \InvalidArgumentException(
					'"' . $key . '" can\'t be used as it is: Cookies Policy Notification Bar decodes this text like a web '
					. 'address before showing it, and ' . $problem . '. Write "percent" instead of a lone %. Nothing was written.'
				);
			}

			return $result;
		}

		// Switches that let tracking run without the visitor clicking anything
		// (consent by scrolling; blocking switched off) are the same kind of
		// decision as a script rule's load time: a Super User's.
		if ((($key === 'autoAcceptAfterScrolling' && $value === '1') || ($key === 'blockCookies' && $value === '0'))
			&& (string) ($stored[$key] ?? '') !== $value && !$actor->authorise('core.admin')) {
			throw new \RuntimeException(
				'"' . $key . '" = ' . $value . ' lets scripts run without the visitor clicking anything, so only a Super '
				. 'User may set it. Nothing was written.'
			);
		}

		return $this->cpnbVetGlobal($key, $value);
	}

	/** One per-language setting (cpnbVet() has found its base name). */
	protected function cpnbVetLocalized(string $key, string $base, mixed $value): mixed
	{
		if (isset(self::$cpnbLocalizedChoices[$base])) {
			return $this->cpnbVetChoice($key, $value, self::$cpnbLocalizedChoices[$base]);
		}

		if (\in_array($base, self::$cpnbLocalizedNumbers, true)) {
			if (!\is_string($value) || preg_match('/^\d{0,6}$/', $value) !== 1) {
				throw new \InvalidArgumentException('"' . $key . '" must be a whole number. Nothing was written.');
			}

			return $value;
		}

		if (\in_array($base, self::$cpnbLocalizedLinks, true)) {
			return $this->cpnbVetLink($key, $value);
		}

		if (\in_array($base, self::$cpnbLocalizedHtml, true)) {
			// CPNB runs custom_text and the shortcode texts through
			// html_entity_decode() before showing them; the message it doesn't.
			return $this->cpnbFilterHtml($key, $value, $base !== 'header_message');
		}

		// A label: button text, alert text, a unit name. CPNB writes these into
		// attributes and button markup, so no HTML and no double quotes.
		return $this->cpnbVetPlain($key, $value, 2000);
	}

	/** One site-wide (not per-language) setting. */
	protected function cpnbVetGlobal(string $key, mixed $value): mixed
	{
		if (isset(self::$cpnbTextPatterns[$key])) {
			[$pattern, $hint] = self::$cpnbTextPatterns[$key];

			if (!\is_string($value) || preg_match($pattern, $value) !== 1) {
				throw new \InvalidArgumentException('"' . $key . '" must be ' . $hint . '. Nothing was written.');
			}

			return $value;
		}

		if (str_contains($key, '_button_class_')) {
			if (!\is_string($value) || preg_match('/^[A-Za-z0-9_ -]{0,255}$/', $value) !== 1) {
				throw new \InvalidArgumentException('"' . $key . '" must be CSS class names (letters, digits, - and _, separated by spaces). Nothing was written.');
			}

			return $value;
		}

		if (\in_array($key, self::$cpnbLinkKeys, true)) {
			return $this->cpnbVetLink($key, $value);
		}

		// Any other free-text setting (including ones a later CPNB adds) may not
		// carry markup or quotes; CPNB's own rules check the rest.
		$rule = $this->cpnbRules()[$key] ?? [];

		if (\is_string($value) && ($rule['type'] ?? '') === 'text' && !isset($rule['pattern'])
			&& preg_match('/[<>"`\\\\]|javascript\s*:/i', $value) === 1) {
			throw new \InvalidArgumentException('"' . $key . '" may not contain < > " ` \\ or a javascript: link. Nothing was written.');
		}

		return \is_string($value) ? $this->cpnbVetLength($key, $value) : $value;
	}

	/** A switch or a choice: one of the listed values. Booleans and "true"/"false" count as 1/0. */
	protected function cpnbVetChoice(string $key, mixed $value, array $options): string
	{
		if (\is_string($value) && \in_array(strtolower($value), ['true', 'false'], true) && $options === ['0', '1']) {
			$value = strtolower($value) === 'true' ? '1' : '0';
		}

		if (!\is_string($value) || !\in_array($value, $options, true)) {
			throw new \InvalidArgumentException('"' . $key . '" must be one of: ' . implode(', ', $options) . '. Nothing was written.');
		}

		return $value;
	}

	/**
	 * A link or image path: http(s), mailto:, tel:, a path on this site, or
	 * #anchor. CPNB writes it into href="…" as it is, where the browser decodes
	 * HTML entities and drops tabs and line breaks, so the scheme is checked on
	 * the value after both (javascript&colon; and java&#9;script: are refused).
	 */
	protected function cpnbVetLink(string $key, mixed $value): string
	{
		if (!\is_string($value)) {
			throw new \InvalidArgumentException('"' . $key . '" must be a link. Nothing was written.');
		}

		$value = trim($value);

		if ($value === '') {
			return $value;
		}

		// Control characters and spaces, which browsers drop from a URL's scheme.
		$seen = (string) preg_replace('/[[:cntrl:] ]+/', '', $this->cpnbDecodeEntities($value));
		$main = explode('#', $seen, 2)[0];

		// Browsers also decode numeric references without the closing ";"
		// (&#106avascript:), which html_entity_decode() leaves alone, so a link
		// may not contain "&#" at all; Joomla's own attribute check runs as well.
		if (preg_match('/[\s"\'<>`\\\\]|&#/', $value) === 1 || InputFilter::checkAttribute(['href', $value])
			|| (preg_match('#^([a-z][a-z0-9+.-]*):#i', $main, $m) === 1 && !\in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true))
			|| str_starts_with($main, '//') || str_contains($main, '\\')) {
			throw new \InvalidArgumentException(
				'"' . $key . '" must be an http(s), mailto: or tel: link, or a path on this site (e.g. /privacy-policy). '
				. 'Nothing was written.'
			);
		}

		return $this->cpnbVetLength($key, $value, 2048);
	}

	/**
	 * What the browser's decodeURI() would do wrong with this text, or null. A
	 * "%" not followed by two hex digits makes it throw (the bar disappears),
	 * as does a sequence that is not valid UTF-8; an encoded < > quote ` or &
	 * would become markup. Encoded letters (a Cyrillic link, say) are fine.
	 */
	protected function cpnbDecodeUriProblem(string $text): ?string
	{
		if (!str_contains($text, '%')) {
			return null;
		}

		if (preg_match('/%(?![0-9A-Fa-f]{2})/', $text) === 1) {
			return 'a % that is not followed by two hex digits makes the browser stop with an error, which hides the bar';
		}

		// decodeURI() leaves escapes of the reserved characters # $ & + , / : ; = ? @
		// as they are, so a link like ?q=a%26b stays safe: drop those first.
		$text    = (string) preg_replace('/%(23|24|26|2B|2C|2F|3A|3B|3D|3F|40)/i', '', $text);
		$decoded = rawurldecode($text);

		if (!mb_check_encoding($decoded, 'UTF-8')) {
			return 'an encoded sequence that is not valid text makes the browser stop with an error, which hides the bar';
		}

		foreach (['<', '>', '"', "'", '`', '&'] as $char) {
			if (substr_count($decoded, $char) !== substr_count($text, $char)) {
				return 'an encoded ' . $char . ' (like %3C) would turn into markup there';
			}
		}

		return null;
	}

	/** HTML entities decoded until nothing changes (&amp;lt; → &lt; → <). */
	protected function cpnbDecodeEntities(string $value): string
	{
		for ($i = 0; $i < 5; $i++) {
			$next = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

			if ($next === $value) {
				break;
			}

			$value = $next;
		}

		return $value;
	}

	/**
	 * Text a visitor sees as HTML: Joomla's Text Filters for the acting account,
	 * as Joomla's own editors apply them. Entities are decoded first, because
	 * CPNB runs custom_text through html_entity_decode() before showing it, so
	 * "&lt;img onerror=…&gt;" would turn into a real tag after the filter ran.
	 * For the texts CPNB decodes that way ($serverDecoded: custom_text and the
	 * shortcode texts), a result that would still gain < > " or ' from one more
	 * decode is refused: Joomla's filter writes a quote inside an attribute
	 * value as &quot;, which CPNB's decode would turn back into a quote that
	 * ends the attribute.
	 */
	protected function cpnbFilterHtml(string $key, mixed $value, bool $serverDecoded = false): string
	{
		if (!\is_string($value)) {
			throw new \InvalidArgumentException('"' . $key . '" must be text. Nothing was written.');
		}

		$value   = $this->cpnbVetLength($key, $value);
		$decoded = $this->cpnbDecodeEntities($value);
		$clean   = (string) ComponentHelper::filterText($decoded);
		$again   = html_entity_decode($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		foreach ($serverDecoded ? ['<', '>', '"', "'"] : [] as $char) {
			if (substr_count($again, $char) !== substr_count($clean, $char)) {
				throw new \InvalidArgumentException(
					'"' . $key . '" contains an encoded < > or quote (like &lt; or &#34;) that would turn into markup when '
					. 'Cookies Policy Notification Bar shows it. Write the HTML itself instead. Nothing was written.'
				);
			}
		}

		if ($clean !== $value) {
			$this->cpnbFiltered[] = $key;
		}

		return $clean;
	}

	/**
	 * Plain text only, for labels and names: CPNB writes these into attributes
	 * (aria-label="…") and button markup, so no HTML, no double quotes, no
	 * backticks. Apostrophes are fine: CPNB's attributes use double quotes.
	 */
	protected function cpnbVetPlain(string $key, mixed $value, int $max = 255): string
	{
		if (!\is_string($value)) {
			throw new \InvalidArgumentException('"' . $key . '" must be text. Nothing was written.');
		}

		$decoded = $this->cpnbDecodeEntities($value);

		if (trim((string) InputFilter::getInstance()->clean($decoded, 'STRING')) !== trim($decoded) || preg_match('/[<>"`]/', $decoded) === 1) {
			throw new \InvalidArgumentException('"' . $key . '" must be plain text, without HTML, double quotes or < >. Nothing was written.');
		}

		return $this->cpnbVetLength($key, $value, $max);
	}

	/**
	 * The per-language base name of a settings key (header_message for
	 * header_message_fr_FR), read from CPNB's own expanded rules rather than
	 * guessed from the shape of the language tag. Null for a key that is not
	 * per-language.
	 */
	protected function cpnbLocalizedBase(string $key): ?string
	{
		if (isset($this->cpnbRules()[$key]) || !isset($this->cpnbExpandedRules()[$key])) {
			return null;
		}

		$best = null;

		foreach ($this->cpnbLocalizedBaseKeys() as $base) {
			if (str_starts_with($key, $base . '_') && ($best === null || \strlen($base) > \strlen($best))) {
				$best = $base;
			}
		}

		return $best;
	}

	protected function cpnbVetLength(string $key, mixed $value, ?int $max = null): mixed
	{
		$max ??= self::$cpnbMaxValueChars;

		if (\is_string($value) && mb_strlen($value) > $max) {
			throw new \InvalidArgumentException('"' . $key . '" is longer than ' . $max . ' characters. Nothing was written.');
		}

		return $value;
	}

	/**
	 * Check the rows of a category, declaration, button or blocking-rule list.
	 * Only values that are new or changed are checked, so rows saved earlier from
	 * CPNB's dashboard are written back exactly as they were.
	 *
	 * Blocking rules (PRO; the free add-on refuses them before this point): a
	 * script rule's code is output on every page, so new or changed code needs a
	 * Super User, as custom_js does. Names, category ids and URL patterns are
	 * plain text, selectors may not carry markup or braces, the element
	 * placeholder message goes through the Text Filters and the background image
	 * must be a link or a path.
	 */
	protected function cpnbVetRows(string $key, mixed $rows, array $stored, User $actor): array
	{
		if (!\is_array($rows)) {
			throw new \InvalidArgumentException('"' . $key . '" must be a list of rows. Nothing was written.');
		}

		$known = [];

		foreach ($this->cpnbRows($stored, $key) as $row) {
			foreach ($row as $field => $v) {
				if (\is_string($v)) {
					$known[$field][$v] = true;
				}
			}
		}

		// Script rules decide when tracking code runs, and a regex URL rule is
		// spliced into the expression CPNB runs over every page's HTML. So any
		// row of those that is new or changed (enabled, load time, category,
		// placement, code copied from another row …) needs a Super User. Removing
		// or reordering existing rows does not.
		$superUser = $actor->authorise('core.admin');
		$changed   = $this->cpnbChangedRows($rows, $this->cpnbRows($stored, $key));

		if ($key === 'block_cookies_group' && $changed !== [] && !$superUser) {
			throw new \RuntimeException('Script blocking rules decide when tracking code runs on every page, so only a Super User may add or change one. Nothing was written.');
		}

		if ($key === 'block_scripts_by_url_group') {
			foreach ($changed as $row) {
				if (($row['block_url_match'] ?? 'contains') === 'regex' && !$superUser) {
					throw new \RuntimeException('A regex URL rule becomes part of the expression Cookies Policy Notification Bar runs over every page, so only a Super User may add or change one. Use match "contains" instead. Nothing was written.');
				}

				$this->cpnbCheckUrlPattern($row);
			}
		}

		// Locking a category (visitors can't refuse it) makes the script rules in it
		// run without consent. With enabled script rules in it, that is a Super
		// User's decision, like changing the rules themselves.
		if ($key === 'cookie_categories_group' && !$superUser) {
			$locked  = [];
			$scripts = [];

			// A list never saved is CPNB's bundled one (where required-cookies is
			// locked), which is what the category tools start from.
			$current = \array_key_exists($key, $stored) ? $stored : $this->cpnbModel($stored)->toApiArray();

			foreach ($this->cpnbRows($current, $key) as $row) {
				if ((string) ($row['cookie_category_checked_by_default'] ?? '') === '2') {
					$locked[(string) ($row['cookie_category_id'] ?? '')] = true;
				}
			}

			foreach ($this->cpnbRows($stored, 'block_cookies_group') as $row) {
				if ((string) ($row['block_cookie_status'] ?? '1') === '1') {
					$scripts[(string) ($row['blockcookiecategory'] ?? '')] = true;
				}
			}

			foreach ($rows as $row) {
				$id = \is_array($row) ? (string) ($row['cookie_category_id'] ?? '') : '';

				if ($id !== '' && (string) ($row['cookie_category_checked_by_default'] ?? '') === '2' && !isset($locked[$id]) && isset($scripts[$id])) {
					throw new \RuntimeException('Category "' . $id . '" has script blocking rules. Locking it would run those scripts for every visitor without consent, so only a Super User may do that. Nothing was written.');
				}
			}
		}

		// A category's name goes into aria-label="…" in the Cookies Manager, so it is plain text.
		$html  = ['cookie_category_description', 'cookie_description', 'block_element_message'];
		$plain = ['cookie_category_id', 'cookie_category_name', 'cookie_name', 'button_name', 'button_id',
			'blockcookiecategory', 'block_cookie_name', 'block_url_name', 'block_element_name'];

		foreach ($rows as $i => $row) {
			if (!\is_array($row)) {
				throw new \InvalidArgumentException('"' . $key . '" row ' . $i . ' is not an object. Nothing was written.');
			}

			foreach ($row as $field => $v) {
				if (!\is_string($v) && $v !== null) {
					throw new \InvalidArgumentException('"' . $key . '.' . $field . '" must be text. Nothing was written.');
				}

				if ($v === null || isset($known[$field][$v])) {
					continue;
				}

				if ($field === 'block_cookie_js_code') {
					if (!$actor->authorise('core.admin')) {
						throw new \RuntimeException(
							'A script blocking rule\'s code is output on every page of the site, so only a Super User may '
							. 'add or change it. Nothing was written.'
						);
					}

					$rows[$i][$field] = $this->cpnbVetLength($field, $v);
				} elseif ($field === 'block_url_pattern') {
					if (preg_match('/[<>"`]/', $v) === 1) {
						throw new \InvalidArgumentException('A URL pattern may not contain < > " or `. Nothing was written.');
					}

					$rows[$i][$field] = $this->cpnbVetLength($field, $v, 1000);
				} elseif ($field === 'block_element_selectors') {
					if (preg_match('/[<>"`{};]/', $v) === 1) {
						throw new \InvalidArgumentException('CSS selectors may not contain < > " ` { } or ;. Nothing was written.');
					}

					$rows[$i][$field] = $this->cpnbVetLength($field, $v, 1000);
				} elseif ($field === 'background_image') {
					$rows[$i][$field] = $this->cpnbVetLink($field, $v);
				} elseif ($field === 'block_cookie_language') {
					// Empty means every language to CPNB, like "*".
				if (preg_match('/^(|\*|[a-z]{2,3}-[A-Z]{2})$/', $v) !== 1) {
						throw new \InvalidArgumentException('A script rule\'s language must be "*" or a tag like en-GB. Nothing was written.');
					}
				} elseif (\in_array($field, $html, true)) {
					$rows[$i][$field] = $this->cpnbFilterHtml($field, $v);
				} elseif (\in_array($field, $plain, true)) {
					$rows[$i][$field] = $this->cpnbVetPlain($field, $v);
				} else {
					$rows[$i][$field] = $this->cpnbVetLength($field, $v, 255);
				}
			}
		}

		return $rows;
	}

	/**
	 * The rows of $rows that are not an unchanged copy of a stored row. Rows are
	 * compared as text with their fields sorted, and each stored row matches
	 * once, so duplicating a stored row counts as a change.
	 */
	protected function cpnbChangedRows(array $rows, array $storedRows): array
	{
		$pool = [];

		foreach ($this->cpnbStringify($storedRows) as $row) {
			if (\is_array($row)) {
				ksort($row);
				$k        = (string) json_encode($row);
				$pool[$k] = ($pool[$k] ?? 0) + 1;
			}
		}

		$changed = [];

		foreach ($rows as $row) {
			if (!\is_array($row)) {
				continue;
			}

			$sorted = $row;
			ksort($sorted);
			$k = (string) json_encode($sorted);

			if (($pool[$k] ?? 0) > 0) {
				$pool[$k]--;
				continue;
			}

			$changed[] = $row;
		}

		return $changed;
	}

	/**
	 * A URL rule's pattern, tested the way CPNB uses it
	 * (helpers/blockscriptsbyurl.php): trimmed, and in regex mode spliced into
	 * its <script src> expression, run on a long address too. A broken or very
	 * slow pattern makes CPNB skip the rule on every page without a word.
	 */
	protected function cpnbCheckUrlPattern(array $row): void
	{
		$pattern = trim((string) ($row['block_url_pattern'] ?? ''));
		$expr    = ($row['block_url_match'] ?? 'contains') === 'regex'
			? (string) preg_replace('/(?<!\\\\)#/', '\\#', $pattern)
			: preg_quote($pattern, '#');
		$tag     = '#<script\b[^>]*\bsrc=("|\')([^"\']*' . $expr . '[^"\']*)\1[^>]*>\s*</script>#i';
		$sample  = '<script src="https://' . str_repeat('a', 4000) . '/x.js"></script>';

		if (@preg_match($tag, $sample) === false || preg_last_error() !== PREG_NO_ERROR) {
			throw new \InvalidArgumentException('URL rule "' . ($row['block_url_name'] ?? '') . '": the pattern is not usable the way Cookies Policy Notification Bar compiles it (broken, or far too slow on a long address), so it would skip the rule. Nothing was written.');
		}
	}

	// -----------------------------------------------------------------------
	// Subforms
	// -----------------------------------------------------------------------

	/**
	 * A subform setting as an ordered list of rows. Accepts the vendor's
	 * keyed-object shape (`{"cookie_categories_group0": {...}}`) and a plain list.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function cpnbRows(array $settings, string $key): array
	{
		$raw = $settings[$key] ?? [];

		if (!\is_array($raw)) {
			return [];
		}

		$rows = [];

		foreach ($raw as $row) {
			if (\is_array($row)) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/** Back to the vendor's shape: keys `<key>0..N`, re-numbered contiguously as the dashboard does. */
	protected function cpnbKeyed(array $rows, string $key): array
	{
		$out = [];

		foreach (array_values($rows) as $i => $row) {
			$out[$key . $i] = $row;
		}

		return $out;
	}

	/**
	 * What the front end does with a category list that was saved EMPTY: from
	 * CPNB 5.1.7 on it shows no categories, before that it fell back to four
	 * hard-coded sample categories (getCookieCategoriesGroup()). A list that was
	 * never saved, or was stored as "" or null, shows the samples in every version,
	 * so pass the stored value itself and not the rows read from it.
	 */
	protected function cpnbEmptyCategoriesShowNone(mixed $list): bool
	{
		return $list === [] && version_compare((string) ($this->cpnbVersion() ?? '0'), '5.1.7', '>=');
	}

	/** Was this subform actually stored, or is the dashboard showing the bundled defaults? */
	protected function cpnbSource(string $key): string
	{
		return \array_key_exists($key, $this->cpnbStoredParams()) ? 'stored' : 'vendor_defaults';
	}
}
