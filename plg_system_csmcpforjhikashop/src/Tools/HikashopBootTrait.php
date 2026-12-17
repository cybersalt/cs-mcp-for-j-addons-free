<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;

/**
 * Everything the HikaShop tools share: finding HikaShop, running its own
 * classes the way its administrator does, its permissions, secret masking and
 * a small engine for HikaShop's simple record types (zones, taxes, coupons…).
 *
 * HikaShop's permissions, as its administrator applies them (6.8.4):
 *  1. core.manage on com_hikashop for every screen (administrator/components/
 *     com_hikashop/hikashop.php:56).
 *  2. core.admin on com_hikashop for Configuration, Views, Emails, Custom
 *     fields and Mass actions (same file, line 61).
 *  3. On the Business edition only, HikaShop's own access levels: the
 *     configuration keys acl_<area>_<view|manage|delete>, each "all" or a list
 *     of Joomla group ids (hikashopController::authorize(),
 *     helpers/helper.php:3251). Read = view, create/change = manage,
 *     delete = delete.
 * Every tool goes through hkExec(), which checks all three, so the AI never
 * does more than the account could do in HikaShop itself.
 */
trait HikashopBootTrait
{
	private static ?bool $hkInstalledCache = null;

	private static array $hkColumnCache = [];

	private static ?array $hkTableListCache = null;

	/** Set while HikaShop code runs under our administrator application. */
	private static int $hkDepth = 0;

	// -----------------------------------------------------------------------
	// Presence and identity
	// -----------------------------------------------------------------------

	/** hikashop_<area>, so a Tool access rule can pick out this add-on's areas. */
	public function getCategory(): string
	{
		return 'hikashop_' . parent::getCategory();
	}

	protected function hkInstalled(): bool
	{
		if (self::$hkInstalledCache !== null) {
			return self::$hkInstalledCache;
		}

		self::$hkInstalledCache = is_file(JPATH_ADMINISTRATOR . '/components/com_hikashop/helpers/helper.php')
			&& $this->hkTableExists('config')
			&& $this->hkTableExists('product');

		return self::$hkInstalledCache;
	}

	protected function hkNotInstalledError(): ToolResult
	{
		return ToolResult::json([
			'ok'    => false,
			'error' => 'HikaShop (com_hikashop) is not installed on this site, or its tables are missing.',
			'note'  => 'HikaShop Starter is free: hikashop.com. This add-on was built against HikaShop 6.8.4.',
		], true);
	}

	/** HikaShop's version, edition name and edition level (0 Starter, 1 Essential, 2 Business). */
	protected function hkEdition(): array
	{
		$rows = $this->db->setQuery(
			$this->db->getQuery(true)
				->select([$this->db->quoteName('config_namekey'), $this->db->quoteName('config_value')])
				->from($this->db->quoteName('#__hikashop_config'))
				->whereIn($this->db->quoteName('config_namekey'), ['version', 'level', 'Starter', 'Essential', 'Business', 'installcomplete', 'main_currency'], \Joomla\Database\ParameterType::STRING)
		)->loadAssocList('config_namekey', 'config_value') ?: [];

		$name = (string) ($rows['level'] ?? 'Starter');

		return [
			'version'          => $rows['version'] ?? null,
			'edition'          => $name,
			'level'            => (int) ($rows[$name] ?? 0),
			'install_complete' => !empty($rows['installcomplete']),
			'main_currency_id' => isset($rows['main_currency']) ? (int) $rows['main_currency'] : null,
		];
	}

	// -----------------------------------------------------------------------
	// Tables
	// -----------------------------------------------------------------------

	/** $name without "#__hikashop_", e.g. 'product'. */
	protected function hkTableExists(string $name): bool
	{
		if (self::$hkTableListCache === null) {
			self::$hkTableListCache = array_map('strtolower', $this->db->getTableList());
		}

		return \in_array(strtolower($this->db->getPrefix() . 'hikashop_' . $name), self::$hkTableListCache, true);
	}

	/** Live column => type for a HikaShop table (custom fields add columns, so never assume). */
	protected function hkColumns(string $table): array
	{
		if (!isset(self::$hkColumnCache[$table])) {
			try {
				self::$hkColumnCache[$table] = $this->db->getTableColumns('#__hikashop_' . $table, true);
			} catch (\Throwable $e) {
				self::$hkColumnCache[$table] = [];
			}
		}

		return self::$hkColumnCache[$table];
	}

	protected function hkCount(string $table, string $where = ''): int
	{
		$q = $this->db->getQuery(true)->select('COUNT(*)')->from($this->db->quoteName('#__hikashop_' . $table));

		if ($where !== '') {
			$q->where($where);
		}

		return (int) $this->db->setQuery($q)->loadResult();
	}

	// -----------------------------------------------------------------------
	// Running HikaShop's own code, with its permissions
	// -----------------------------------------------------------------------

	/**
	 * For tools that take no arguments (schema properties = an empty object).
	 * refuseUnknownArguments() fails on that empty object before MCP for J
	 * 2.17.0 (TypeError in array_keys()), so these tools check here instead.
	 */
	protected function hkRefuseArguments(array $arguments): void
	{
		if ($arguments !== []) {
			throw new McpException(-32602, $this->getName() . ' has no argument named ' . implode(', ', array_keys($arguments)) . '.');
		}
	}

	/**
	 * The one entry point for every tool. Checks, in HikaShop's own order:
	 * signed-in account, core.manage on com_hikashop, core.admin for the
	 * administrator-only screens, then (Business edition) acl_<area>_<action>.
	 * Then runs $fn with HikaShop loaded under an administrator application
	 * whose identity is the MCP account, and turns its return value into a
	 * ToolResult. Messages HikaShop queued (it reports most failures that way)
	 * come back as `hikashop_messages`.
	 *
	 * @param callable():(ToolResult|array) $fn
	 */
	protected function hkExec(User $actor, string $acl, string $action, callable $fn, bool $adminOnly = false): ToolResult
	{
		if (!$this->hkInstalled()) {
			return $this->hkNotInstalledError();
		}

		if ($actor->guest || (int) $actor->id === 0) {
			throw new \RuntimeException('HikaShop tools need a signed-in Joomla account.');
		}

		if (!$actor->authorise('core.manage', 'com_hikashop')) {
			throw new \RuntimeException(
				'Refused: the Joomla account this AI app acts for does not have "Access Administration Interface" '
				. '(core.manage) on HikaShop, which every HikaShop administrator screen needs. '
				. 'MCP for J never lets the AI do more than that account could do in HikaShop itself.'
			);
		}

		if ($adminOnly && !$actor->authorise('core.admin', 'com_hikashop')) {
			throw new \RuntimeException(
				'Refused: HikaShop only lets accounts with "Configure ACL & Options" (core.admin) on HikaShop '
				. 'open this screen (Configuration, Views, Emails, Custom fields and Mass actions). '
				. 'MCP for HikaShop also keeps changes to payment and shipping methods to those accounts.'
			);
		}

		[$result, $messages] = $this->hkRun($actor, function () use ($actor, $acl, $action, $fn) {
			$this->hkRequireHikaAcl($actor, $acl, $action);

			return $fn();
		});

		if (\is_array($result)) {
			$isError = isset($result['ok']) && $result['ok'] === false;

			if ($messages !== []) {
				$result['hikashop_messages'] = $messages;
			}

			return ToolResult::json($result, $isError);
		}

		return $result;
	}

	/**
	 * HikaShop's own access levels (Business edition only, like HikaShop):
	 * acl_<area>_<view|manage|delete>, "all" or a comma list of group ids,
	 * checked with HikaShop's own hikashop_isAllowed() for this account.
	 */
	protected function hkRequireHikaAcl(User $actor, string $acl, string $action): void
	{
		if ($acl === '' || !\function_exists('hikashop_level') || !hikashop_level(2)) {
			return;
		}

		$config = hikashop_config();
		$key    = 'acl_' . $acl . '_' . $action;

		if (!hikashop_isAllowed($config->get($key, 'all'), (int) $actor->id)) {
			throw new \RuntimeException(
				'Refused: HikaShop\'s access level "' . $key . '" (HikaShop → Configuration → Access level) '
				. 'does not include any group of the account this AI app acts for. '
				. 'MCP for J never lets the AI do more than that account could do in HikaShop itself.'
			);
		}
	}

	/** Does the account pass HikaShop's own access level? For optional parts of a result. */
	protected function hkAllowed(User $actor, string $acl, string $action): bool
	{
		if (!\function_exists('hikashop_level') || !hikashop_level(2)) {
			return true;
		}

		return (bool) hikashop_isAllowed(hikashop_config()->get('acl_' . $acl . '_' . $action, 'all'), (int) $actor->id);
	}

	/**
	 * Run $fn with an administrator application installed as the global
	 * application and the MCP account as its identity, HikaShop's helper and
	 * languages loaded, then restore. Returns [result, messages].
	 */
	protected function hkRun(User $actor, callable $fn): array
	{
		if (self::$hkDepth > 0) {
			return [$fn(), []];
		}

		$original = Factory::$application;
		// HikaShop's helper asks for the document (to add its CSS / JS). Under our
		// administrator application Factory would build an HTML document and keep
		// it in a global, and the API request would then answer with that instead
		// of its JSON document: an HTTP 500 for every call. Put the original back.
		$document = Factory::$document;
		$obLevel  = ob_get_level();
		$admin    = null;

		try {
			$container = Factory::getContainer();
			// A fresh, empty input: HikaShop's classes read the request in places
			// (hikaInput::get()); they must not read the MCP request as a form post.
			$input = class_exists(\Joomla\CMS\Input\Input::class) ? new \Joomla\CMS\Input\Input([]) : new \Joomla\Input\Input([]);
			$admin = new HikashopAdminApplication($input, $container->get('config'), null, $container);
			$admin->setDispatcher($container->get(\Joomla\Event\DispatcherInterface::class));
			$admin->setLogger($container->get(\Psr\Log\LoggerInterface::class));
			$admin->setSession($container->get(\Joomla\Session\SessionInterface::class));
			$admin->setUserFactory($container->get(\Joomla\CMS\User\UserFactoryInterface::class));
			$admin->setMenuFactory($container->get(\Joomla\CMS\Menu\MenuFactoryInterface::class));
			$admin->loadLanguage();
			$admin->loadIdentity($actor);
			Factory::$application = $admin;
			// HikaShop and its plugins ask the application for its document
			// ($app->getDocument()->getType()); give it one (put back in finally).
			$admin->loadDocument();
			self::$hkDepth++;

			if (!\defined('DS')) {
				\define('DS', DIRECTORY_SEPARATOR);
			}

			// In its own scope: helper.php is written to be included at file level and
			// sets plain variables ($app, $admin, $lang, $db…) that would overwrite
			// this method's own (seen: $admin became true, the restored application a string).
			(static function (): void {
				require_once JPATH_ADMINISTRATOR . '/components/com_hikashop/helpers/helper.php';
			})();

			$lang = $admin->getLanguage();
			$lang->load('com_hikashop', JPATH_SITE) || $lang->load('com_hikashop', JPATH_ADMINISTRATOR);
			$lang->load('com_hikashop', JPATH_ADMINISTRATOR);

			$result = $fn();

			return [$result, $this->hkMessages($admin)];
		} finally {
			self::$hkDepth = max(0, self::$hkDepth - 1);
			Factory::$application = $original;
			Factory::$document    = $document;

			while (ob_get_level() > $obLevel) {
				ob_end_clean();
			}
		}
	}

	/** Messages HikaShop queued on our application (errors and warnings mostly). */
	private function hkMessages(?object $app): array
	{
		if ($app === null || !method_exists($app, 'getMessageQueue')) {
			return [];
		}

		$out = [];

		foreach ((array) $app->getMessageQueue(true) as $m) {
			$text = trim(strip_tags((string) ($m['message'] ?? '')));

			if ($text !== '') {
				$out[] = ['type' => (string) ($m['type'] ?? 'message'), 'message' => $text];
			}
		}

		return $out;
	}

	/** A HikaShop class (inside hkRun()). */
	protected function hkClass(string $name): object
	{
		$obj = hikashop_get('class.' . $name);

		if (!\is_object($obj)) {
			throw new \RuntimeException('HikaShop\'s class.' . $name . ' is not available on this site.');
		}

		return $obj;
	}

	/** HikaShop's edition test (inside hkRun()). */
	protected function hkLevel(int $level): bool
	{
		return \function_exists('hikashop_level') && hikashop_level($level);
	}

	// -----------------------------------------------------------------------
	// Secrets and personal data
	// -----------------------------------------------------------------------

	/** Does a config / params key hold a credential? Matched by pattern so new keys are caught too. */
	protected function hkIsSecretKey(string $key): bool
	{
		return (bool) preg_match(
			'/(api_?key|apikey|secret|password|passwd|passphrase|pwd|_pass$|^pass$|token|private_?key|access_?key|signature|webhook|encrypt|credential|client_id$|merchant_?key|license|licence|_key$|^key$|hash$|salt|sha_?(in|out)|md5|shared|hmac|app_?id$|magic|pepper)/i',
			$key
		);
	}

	/** "••••" plus the last 4 characters, only for long values (keys, tokens); a password-length secret shows nothing. */
	protected function hkMask(mixed $value): string
	{
		$value = \is_scalar($value) ? (string) $value : json_encode($value);

		if ($value === '' || $value === false) {
			return '';
		}

		return '••••' . (mb_strlen((string) $value) >= 24 ? mb_substr((string) $value, -4) : '');
	}

	/**
	 * How each column is cleaned before HikaShop's class saves it: what HikaShop 6.8.4's own
	 * form does for that record (its saveForm() methods clean; class->save(), which the tools
	 * call, does not), because HikaShop prints many of these columns without escaping.
	 *  text   strip_tags(), then Joomla's InputFilter "string" clean
	 *  safe   InputFilter "string" clean only (HikaShop keeps safe HTML)
	 *  html   Joomla's text filters for the account (HikaShop keeps the HTML as typed)
	 *  key    a name other rows point to: text, and no < > " ` or control characters
	 *  lkey   a-z, 0-9 and _ only (HikaShop forces this for order statuses and custom fields)
	 *  htmlsafe  html, then the safe filter (editor custom fields)
	 *  url    http(s) or a path on the site
	 *  email  an e-mail address
	 *  idlist digits and commas; acllist a-z, 0-9 and commas
	 * '*' = every column not listed. HikaShop custom fields: safe, html for the editor type.
	 */
	private static array $hkClean = [
		'zone'           => ['*' => 'text', 'zone_namekey' => 'key'],
		'currency'       => ['*' => 'text', 'currency_symbol' => 'safe', 'currency_format' => 'safe'],
		'tax'            => ['*' => 'text', 'tax_namekey' => 'key'],
		'taxation'       => ['*' => 'text', 'tax_namekey' => 'key', 'zone_namekey' => 'key', 'category_namekey' => 'key'],
		'discount'       => ['*' => 'text'],
		'payment'        => ['*' => 'text', 'payment_description' => 'html'],
		'shipping'       => ['*' => 'text', 'shipping_description' => 'html'],
		'plugin'         => ['*' => 'text', 'plugin_description' => 'html', 'plugin_type' => 'lkey', 'plugin_access' => 'acllist'],
		'warehouse'      => ['*' => 'text'],
		'badge'          => ['*' => 'text', 'badge_url' => 'url'],
		'characteristic' => ['*' => 'safe'],
		'orderstatus'    => ['*' => 'safe', 'orderstatus_namekey' => 'lkey', 'orderstatus_description' => 'html'],
		'vote'           => ['*' => 'text', 'vote_comment' => 'safe', 'vote_answer' => 'safe', 'vote_email' => 'email'],
		'field'          => ['*' => 'text', 'field_namekey' => 'lkey', 'field_value' => 'safe', 'field_default' => 'safe'],
		'address'        => ['*' => 'safe'],
		'withdrawal'     => ['*' => 'safe'],
		'massaction'     => ['*' => 'safe'],
		'product'        => ['*' => 'safe', 'product_description' => 'html', 'product_url' => 'url', 'product_canonical' => 'url', 'product_access' => 'acllist'],
		'category'       => ['*' => 'safe', 'category_description' => 'html', 'category_product_page_info' => 'html', 'category_namekey' => 'key', 'category_canonical' => 'url', 'category_access' => 'acllist'],
		'user'           => ['*' => 'safe', 'user_email' => 'email'],
		'order'          => ['*' => 'safe'],
		'file'           => ['*' => 'text'],
		'price'          => ['*' => 'safe', 'price_access' => 'acllist', 'price_users' => 'idlist'],
		'history'        => ['*' => 'safe'],
	];

	/** HikaShop custom-field columns of a table (#__hikashop_field, field_table = $table): namekey => field type. */
	protected function hkCustomFieldColumns(string $table): array
	{
		static $cache = [];

		if (!isset($cache[$table])) {
			$cache[$table] = $this->hkTableExists('field')
				? ($this->db->setQuery('SELECT field_namekey, field_type FROM #__hikashop_field WHERE field_table = ' . $this->db->quote($table))->loadAssocList('field_namekey', 'field_type') ?: [])
				: [];
		}

		return $cache[$table];
	}

	/** The cleaning rule for $table.$col (see $hkClean). */
	protected function hkCleanRule(string $table, string $col): string
	{
		$rules = self::$hkClean[$table] ?? ['*' => 'safe'];

		if (isset($rules[$col])) {
			return $rules[$col];
		}

		$fields = $this->hkCustomFieldColumns($table);

		if (isset($fields[$col])) {
			return $fields[$col] === 'wysiwyg' ? 'htmlsafe' : 'safe';
		}

		return $rules['*'];
	}

	/**
	 * A value for $table.$col, cleaned by its rule (inside hkRun(), where the application's
	 * identity is the account). Throws InvalidArgumentException when the value is refused.
	 * Lists and objects are left to the caller.
	 */
	protected function hkCleanValue(string $table, string $col, mixed $val): mixed
	{
		if (!\is_string($val) || $val === '') {
			return $val;
		}

		// Settings HikaShop keeps serialized, given back as the stored string (get_ tools return them so).
		if (\in_array($table . '.' . $col, ['currency.currency_locale', 'field.field_options'], true)) {
			$decoded = $this->hkDecodeParams($val);

			if (!\is_array($decoded) && !\is_object($decoded)) {
				throw new \InvalidArgumentException($col . ' must be an object of settings.');
			}

			return $this->hkCleanList($table, $col, (array) $decoded);
		}

		$rule = $this->hkCleanRule($table, $col);

		switch ($rule) {
			case 'htmlsafe': // an editor custom field: HikaShop's admin cleans those too
				return $this->hkSafeText((string) $this->hkFilterText($val));

			case 'html':
				$val = (string) $this->hkFilterText($val);

				// HikaShop cleans the product description too unless its "safe product description" option is off.
				return $table === 'product' && $col === 'product_description' && (int) hikashop_config()->get('safe_product_description', 1)
					? $this->hkSafeText($val) : $val;

			case 'safe':
				return $this->hkSafeText($val);

			case 'key':
				// Checked before cleaning: a name quietly cut short ("a<b" → "a") would point at the wrong record.
				if (preg_match('/[[:cntrl:]<>"`]/', $val) || $this->hkPlainText($val) !== $val) {
					throw new \InvalidArgumentException($col . ' is a name other HikaShop records point to: no < > " ` or control characters.');
				}

				// class.zone getChildren() / addChildren() read an all-digit namekey as a zone id.
				if ($col === 'zone_namekey' && ctype_digit($val)) {
					throw new \InvalidArgumentException('zone_namekey cannot be only digits: HikaShop would read it as a zone id.');
				}

				return $val;

			case 'lkey':
				if (!preg_match('/^[a-z0-9_]{1,50}$/', $val)) {
					throw new \InvalidArgumentException($col . ' takes a-z, 0-9 and _ only, at most 50 characters (as HikaShop\'s own form).');
				}

				return $val;

			case 'url':
				$val = $this->hkPlainText($val);

				if (!$this->hkIsSafeUrl($val)) {
					throw new \InvalidArgumentException($col . ' must be an http(s) address or a path on this site.');
				}

				return $val;

			case 'email':
				// HikaShop stores '0' as a review's e-mail when the shopper gave none (classes/vote.php).
				if ($table === 'vote' && $val === '0') {
					return '0';
				}

				$val = trim($this->hkPlainText($val));

				if (!filter_var($val, FILTER_VALIDATE_EMAIL)) {
					throw new \InvalidArgumentException($col . ' is not a valid e-mail address.');
				}

				return $val;

			case 'idlist':
				if (!preg_match('/^[0-9,]*$/', $val)) {
					throw new \InvalidArgumentException($col . ' takes ids separated by commas.');
				}

				return $val;

			case 'acllist':
				if (!preg_match('/^[a-z0-9,]*$/', $val)) {
					throw new \InvalidArgumentException($col . ' takes "all" or group ids separated by commas.');
				}

				return $val;

			default: // text
				return $this->hkPlainText($val);
		}
	}

	/**
	 * A list or object value for $table.$col, in the format HikaShop's own form stores it:
	 * id lists the class turns into ",1,2," (discounts) or that HikaShop keeps as ",1,2,"
	 * (badges, custom-field products / payment / shipping), the currency's locale and a custom
	 * field's options PHP-serialized, payment / shipping currency and shipping-method lists as
	 * arrays (their classes join them), tax rule zones "a,b" and customer types ",a,b,",
	 * multi-value custom fields "a,b", anything else JSON (as before) with every value cleaned.
	 * An empty list clears every one of these named lists.
	 */
	protected function hkCleanList(string $table, string $col, array $val): mixed
	{
		$ints = static function (array $v) use ($col): array {
			foreach ($v as $x) {
				if (!(\is_int($x) && $x >= 0) && !(\is_string($x) && ctype_digit($x))) {
					throw new \InvalidArgumentException($col . ' takes a list of ids.');
				}
			}

			return array_values(array_map('intval', $v));
		};

		// One text value per entry of a list (no nested lists), each cleaned by the rule for $t.$c.
		$texts = function (array $v, string $t, string $c) use ($col): array {
			$out = [];

			foreach ($v as $x) {
				if (\is_array($x) || \is_object($x)) {
					throw new \InvalidArgumentException($col . ' takes a list of plain values.');
				}

				$out[] = (string) $this->hkCleanValue($t, $c, (string) $x);
			}

			return $out;
		};

		// Each entry exactly as sent must match $re: checked before any cleaning, so nothing is cut down to another value.
		$exact = static function (array $v, string $re, string $message): void {
			foreach ($v as $x) {
				if (!\is_string($x) || !preg_match($re, $x)) {
					throw new \InvalidArgumentException($message);
				}
			}
		};

		switch ($table . '.' . $col) {
			case 'discount.discount_product_id':
			case 'discount.discount_category_id':
			case 'discount.discount_user_id':
			case 'discount.discount_exclude_product_id':
			case 'discount.discount_exclude_category_id':
				// class.discount save() stores a list as ",1,2," but skips an empty one, so [] clears it as "".
				return ($v = $ints($val)) === [] ? '' : $v;

			case 'discount.discount_zone_id':
				$v = $texts($val, 'zone', 'zone_namekey');

				return $v === [] ? '' : $v;

			case 'payment.payment_currency':
			case 'shipping.shipping_currency':
				// classes/payment.php and shipping.php save() turn the list into ",1,2," ("" when empty).
				return $ints($val);

			case 'payment.payment_shipping_methods':
				// "<shipping type>_<shipping id>" each (the payment form's values); payment save() joins them with new lines.
				// HikaShop's payment form splits each at the first "_" into type and id.
				$exact($val, '/^[A-Za-z0-9\-]{1,60}_[0-9]{1,10}$/', $col . ' takes shipping methods as "<type>_<id>", e.g. "manual_1".');

				return $texts($val, 'payment', $col);

			case 'payment.payment_images':
			case 'shipping.shipping_images':
				// Image names from HikaShop's payment / shipping image folder, joined with commas
				// (controllers/plugins.php). HikaShop prints them inside an <img> address.
				$exact($val, '/^(?!.*\.\.)[A-Za-z0-9_\-. ]{1,100}$/', $col . ' takes image names such as "visa" or "mastercard".');

				return implode(',', $texts($val, $table, $col));

			case 'taxation.zone_namekey':
				// As classes/taxation.php saveForm(): "a,b".
				return implode(',', $texts($val, 'taxation', 'zone_namekey'));

			case 'taxation.taxation_type':
				// As classes/taxation.php saveForm(): ",a,b," ("" when empty).
				$exact($val, '/^[A-Za-z0-9_\-]{1,100}$/', 'taxation_type takes customer types such as "individual" or "company".');

				return ($v = $texts($val, 'taxation', 'taxation_type')) === [] ? '' : ',' . implode(',', $v) . ',';

			case 'badge.badge_discount_id':
			case 'badge.badge_category_id':
			case 'badge.badge_product_id':
			case 'field.field_products':
			case 'field.field_payment_id':
			case 'field.field_shipping_id':
				return ($v = $ints($val)) === [] ? '' : ',' . implode(',', $v) . ',';

			case 'currency.currency_locale':
				// As classes/currency.php saveForm().
				$out = [];

				foreach ($val as $k => $v) {
					$k = (string) $k;

					if (!preg_match('/^[a-z_]+$/', $k) || \is_array($v) || \is_object($v)) {
						throw new \InvalidArgumentException('currency_locale.' . $k . ' is not a locale setting.');
					}

					$out[$k] = match (true) {
						$k === 'mon_grouping'       => (string) preg_replace('#[^0-9,]#', '', (string) $v),
						$k === 'rounding_increment' => $v === '' || $v === null ? '' : (float) $v,
						\in_array($k, ['mon_thousands_sep', 'mon_decimal_point', 'negative_sign', 'positive_sign'], true) => mb_substr(strip_tags((string) $v), 0, 1),
						default                     => (int) $v,
					};
				}

				return serialize($out);

			case 'field.field_options':
				// As classes/field.php saveForm(): every value through Joomla's text filters, then serialized.
				return serialize($this->hkCleanTree($val, fn (string $s): string => trim((string) $this->hkFilterText($s))));

			default:
				// A multi-value custom field (checkbox, multiple dropdown...): HikaShop's field class
				// stores the values joined with commas (classes/field.php _getDataFromForm).
				if (isset($this->hkCustomFieldColumns($table)[$col])) {
					return implode(',', $texts($val, $table, $col));
				}

				return json_encode($this->hkCleanTree($val, fn (string $s): string => $this->hkSafeText($s)));
		}
	}

	/** Every string (keys too) of a nested list cleaned with $fn; keys that are not plain names are refused. */
	protected function hkCleanTree(array $val, callable $fn, int $depth = 0): array
	{
		if ($depth > 4) {
			throw new \InvalidArgumentException('That value is nested too deeply.');
		}

		$out = [];

		foreach ($val as $k => $v) {
			if (!\is_int($k) && !preg_match('/^[A-Za-z0-9_\-. ]{1,100}$/', (string) $k)) {
				throw new \InvalidArgumentException('"' . $k . '" is not a setting name.');
			}

			$out[$k] = \is_array($v) || \is_object($v) ? $this->hkCleanTree((array) $v, $fn, $depth + 1) : (\is_string($v) ? $fn($v) : $v);
		}

		return $out;
	}

	/**
	 * One setting of a payment or shipping method, as HikaShop's plugin form saves it
	 * (controllers/plugins.php): strip_tags() on every value except the two HikaShop keeps
	 * as HTML. Nested settings are cleaned the same way.
	 */
	protected function hkCleanParam(string $key, mixed $value): mixed
	{
		if (\is_array($value) || \is_object($value)) {
			return $this->hkCleanTree((array) $value, fn (string $s): string => strip_tags($s));
		}

		if (!\is_string($value)) {
			return $value;
		}

		return \in_array($key, ['information', 'shipping_override_address_text'], true) ? (string) $this->hkFilterText($value) : strip_tags($value);
	}

	/** HikaShop's "safe HTML" filter: Joomla's InputFilter "string" clean (forbidden tags and attributes removed). */
	protected function hkSafeText(string $value): string
	{
		return (string) \Joomla\CMS\Filter\InputFilter::getInstance([], [], 1, 1)->clean($value, 'string');
	}

	/** What HikaShop's forms do to a plain text value: strip_tags(), then the safe HTML filter. */
	protected function hkPlainText(string $value): string
	{
		return $this->hkSafeText(strip_tags($value));
	}

	/**
	 * A link HikaShop prints, unescaped, as an href: http(s) or a path on the site. Never another scheme
	 * (javascript:, data:), nothing that leaves the attribute (quotes, < >), no white space (browsers drop it
	 * inside a scheme), and no entities ("javascript&colon;") unless it already starts with http(s)://.
	 */
	protected function hkIsSafeUrl(string $url): bool
	{
		if ($url === '') {
			return true;
		}

		if (preg_match('/[[:cntrl:]\s"\'<>`\\\\]/', $url)) {
			return false;
		}

		if (preg_match('#^https?://#i', $url)) {
			return true;
		}

		// A path on the site: no scheme, no "//host" and no entities before the query string ("index.php?a=1&b=2" is fine).
		$path = explode('?', $url, 2)[0];

		return !str_starts_with($path, '//') && !str_contains($path, '&') && !preg_match('#^[^/\#]*:#', $path);
	}

	/**
	 * Joomla's text filters (Global Configuration → Text Filters) for the account
	 * the AI acts for, as Joomla's own editors apply them. Inside hkRun(), where
	 * the application's identity is that account.
	 */
	protected function hkFilterText(mixed $value): mixed
	{
		return \is_string($value) && $value !== '' ? \Joomla\CMS\Component\ComponentHelper::filterText($value) : $value;
	}

	protected function hkIsMasked(mixed $value): bool
	{
		return \is_string($value) && str_starts_with($value, '••••');
	}

	/** Mask every secret-looking key of a params object / array, recursively; $extra = more keys to mask. */
	protected function hkMaskParams(mixed $params, bool $reveal = false, array $extra = []): mixed
	{
		if ($reveal || (!\is_array($params) && !\is_object($params))) {
			return $params;
		}

		$out = [];

		foreach ((array) $params as $k => $v) {
			if (\is_array($v) || \is_object($v)) {
				$out[$k] = $this->hkMaskParams($v, false, $extra);
			} elseif (($this->hkIsSecretKey((string) $k) || \in_array((string) $k, $extra, true)) && $v !== '' && $v !== null) {
				$out[$k] = $this->hkMask($v);
			} else {
				$out[$k] = $v;
			}
		}

		return $out;
	}

	/**
	 * Settings a HikaShop payment / shipping plugin labels as secret ("HIKA_PASSWORD",
	 * "…_CLIENT_SECRET", "DPS Password") even when the key itself looks harmless.
	 * HikaShop plugins describe their settings in $pluginConfig: key => [label, type, …].
	 * $group: payment or shipping. Inside hkRun().
	 */
	protected function hkPluginSecretKeys(string $group, string $element): array
	{
		static $cache = [];
		$id = $group . '/' . $element;

		if (isset($cache[$id])) {
			return $cache[$id];
		}

		$keys = [];

		if ($element !== '' && preg_match('/^[a-z0-9_]+$/i', $element) && \function_exists('hikashop_import')) {
			try {
				$plugin = hikashop_import('hikashop' . $group, $element);
			} catch (\Throwable) {
				$plugin = null;
			}

			foreach (\is_object($plugin) && isset($plugin->pluginConfig) && \is_array($plugin->pluginConfig) ? $plugin->pluginConfig : [] as $k => $def) {
				$label = \is_array($def) ? (string) ($def[0] ?? '') : '';
				$type  = \is_array($def) ? strtolower((string) ($def[1] ?? '')) : '';

				// "Signature type", "Key Version", "Hash method" describe a setting, they are not one.
				if ($type === 'password' || ($label !== '' && !preg_match('/(type|version|method)$/i', trim($label))
					&& ($this->hkIsSecretKey($label) || $this->hkIsSecretKey(\Joomla\CMS\Language\Text::_($label))))) {
					$keys[] = (string) $k;
				}
			}
		}

		return $cache[$id] = $keys;
	}

	/** reveal: true needs core.admin on com_hikashop (a Super User passes). Asking without it is refused. */
	/** A mass action's secrets in full: Super Users, who alone may save and run mass actions here. */
	protected function hkRevealSuperUserOnly(string $key, bool $reveal, User $actor): void
	{
		if ($reveal && $key === 'massaction' && !$actor->authorise('core.admin')) {
			throw new \RuntimeException('reveal: true on mass actions needs a Super User (only Super Users save and run them here).');
		}
	}

	protected function hkMayReveal(array $arguments, User $actor): bool
	{
		if (empty($arguments['reveal'])) {
			return false;
		}

		if (!$actor->authorise('core.admin', 'com_hikashop')) {
			throw new \RuntimeException(
				'reveal: true needs "Configure ACL & Options" (core.admin) on HikaShop. Run the tool without reveal to see masked values.'
			);
		}

		return true;
	}

	/** Decode a HikaShop params column (serialized or JSON) safely. */
	protected function hkDecodeParams(mixed $raw): mixed
	{
		if (!\is_string($raw) || $raw === '') {
			return $raw;
		}

		if (\function_exists('hikashop_unserialize')) {
			$v = hikashop_unserialize($raw);

			return $v === false ? $raw : $v;
		}

		$first = substr($raw, 0, 1);

		if ($first === '{' || $first === '[') {
			$v = json_decode($raw, true);

			return json_last_error() === JSON_ERROR_NONE ? $v : $raw;
		}

		return $raw;
	}

	// -----------------------------------------------------------------------
	// Argument helpers
	// -----------------------------------------------------------------------

	protected function hkLimit(array $a, int $default = 50, int $max = 200): int
	{
		$v = isset($a['limit']) ? (int) $a['limit'] : $default;

		return max(1, min($max, $v));
	}

	protected function hkOffset(array $a): int
	{
		return max(0, (int) ($a['offset'] ?? 0));
	}

	protected function hkLike(string $value): string
	{
		return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value) . '%';
	}

	/** Positive int ids from an array argument, at most $max. */
	protected function hkIds(array $a, string $key, int $max = 200): array
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($a[$key] ?? [])), static fn (int $i) => $i > 0)));

		if ($ids === []) {
			throw new \InvalidArgumentException($key . ' must list at least one positive id.');
		}

		if (\count($ids) > $max) {
			throw new \InvalidArgumentException($key . ' lists ' . \count($ids) . ' ids; the most at once is ' . $max . '.');
		}

		return $ids;
	}

	/** A date argument (ISO 8601 / "Y-m-d H:i:s" / unix) as a unix time, or null. */
	protected function hkTime(mixed $value, string $field): ?int
	{
		if ($value === null || $value === '') {
			return null;
		}

		if (\is_int($value) || (\is_string($value) && ctype_digit($value))) {
			return (int) $value;
		}

		$t = strtotime((string) $value);

		if ($t === false) {
			throw new \InvalidArgumentException($field . ': "' . $value . '" is not a date (use YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).');
		}

		return $t;
	}

	protected function hkDate(mixed $unix): ?string
	{
		$unix = (int) $unix;

		return $unix > 0 ? gmdate('Y-m-d H:i:s', $unix) . ' UTC' : null;
	}

	protected function hkPagingSchema(): array
	{
		return [
			'limit'  => ['type' => 'integer', 'description' => 'Rows to return, 1-200 (default 50).'],
			'offset' => ['type' => 'integer', 'description' => 'Rows to skip, for paging.'],
		];
	}

	// -----------------------------------------------------------------------
	// Simple record types: one engine for list / get / save / delete
	// -----------------------------------------------------------------------

	/**
	 * Record types HikaShop stores in one table and saves through its own
	 * class (so its plugins see the change). Keys:
	 *  table, pk (primary key; string for tax rates), class (class.<x>),
	 *  acl (HikaShop access-level area), admin (core.admin screen),
	 *  label, search (LIKE columns), filters (column => int|string),
	 *  order (default sort column), dir, params (serialized params column,
	 *  masked on read, merged on write), readonly (columns a save never
	 *  writes), personal (columns shown only to accounts that may manage
	 *  users), level (HikaShop edition level the type needs), admin_write
	 *  (reading needs core.manage, creating / changing / deleting core.admin:
	 *  payment and shipping methods, where a changed receiver e-mail or
	 *  notification URL sends the shop's money elsewhere).
	 */
	private static array $hkEntities = [
		'zone' => [
			'table' => 'zone', 'pk' => 'zone_id', 'class' => 'zone', 'acl' => 'zone', 'label' => 'zone',
			'search' => ['zone_name', 'zone_name_english', 'zone_namekey', 'zone_code_2', 'zone_code_3'],
			'filters' => ['zone_type' => 'string', 'zone_published' => 'int', 'zone_currency_id' => 'int'],
			'order' => 'zone_name_english', 'readonly' => [], 'auto_namekey' => 'zone_namekey',
		],
		'currency' => [
			'table' => 'currency', 'pk' => 'currency_id', 'class' => 'currency', 'acl' => 'currency', 'label' => 'currency',
			'search' => ['currency_name', 'currency_code', 'currency_symbol'],
			'filters' => ['currency_published' => 'int', 'currency_displayed' => 'int'],
			'order' => 'currency_code', 'readonly' => ['currency_modified'],
		],
		'tax' => [
			'table' => 'tax', 'pk' => 'tax_namekey', 'pk_string' => true, 'class' => 'tax', 'acl' => 'tax', 'label' => 'tax rate',
			'search' => ['tax_namekey'], 'filters' => [], 'order' => 'tax_namekey', 'readonly' => [],
		],
		'taxation' => [
			'table' => 'taxation', 'pk' => 'taxation_id', 'class' => 'taxation', 'acl' => 'taxation', 'label' => 'tax rule',
			'search' => ['tax_namekey', 'zone_namekey', 'category_namekey', 'taxation_note'],
			'filters' => ['taxation_published' => 'int', 'tax_namekey' => 'string', 'category_namekey' => 'string', 'zone_namekey' => 'string', 'taxation_type' => 'string'],
			'order' => 'taxation_ordering', 'readonly' => [],
		],
		'discount' => [
			'table' => 'discount', 'pk' => 'discount_id', 'class' => 'discount', 'acl' => 'discount', 'label' => 'discount or coupon',
			'search' => ['discount_code'],
			'filters' => ['discount_type' => 'string', 'discount_published' => 'int'],
			'order' => 'discount_id', 'dir' => 'DESC', 'readonly' => ['discount_used_times'],
		],
		'payment' => [
			'table' => 'payment', 'pk' => 'payment_id', 'class' => 'payment', 'acl' => 'plugins', 'label' => 'payment method',
			'search' => ['payment_name', 'payment_type', 'payment_alias'],
			'filters' => ['payment_published' => 'int', 'payment_type' => 'string'],
			'order' => 'payment_ordering', 'params' => 'payment_params', 'readonly' => [], 'admin_write' => true,
		],
		'shipping' => [
			'table' => 'shipping', 'pk' => 'shipping_id', 'class' => 'shipping', 'acl' => 'plugins', 'label' => 'shipping method',
			'search' => ['shipping_name', 'shipping_type', 'shipping_alias'],
			'filters' => ['shipping_published' => 'int', 'shipping_type' => 'string'],
			'order' => 'shipping_ordering', 'params' => 'shipping_params', 'readonly' => [], 'admin_write' => true,
		],
		'warehouse' => [
			'table' => 'warehouse', 'pk' => 'warehouse_id', 'class' => 'warehouse', 'acl' => 'warehouse', 'label' => 'warehouse',
			'search' => ['warehouse_name'], 'filters' => ['warehouse_published' => 'int'],
			'order' => 'warehouse_ordering', 'readonly' => ['warehouse_created', 'warehouse_modified'],
		],
		'badge' => [
			'table' => 'badge', 'pk' => 'badge_id', 'class' => 'badge', 'acl' => 'badge', 'label' => 'badge',
			'search' => ['badge_name'], 'filters' => ['badge_published' => 'int', 'badge_product_id' => 'string', 'badge_category_id' => 'string'],
			'order' => 'badge_ordering', 'readonly' => [],
		],
		'characteristic' => [
			'table' => 'characteristic', 'pk' => 'characteristic_id', 'class' => 'characteristic', 'acl' => 'characteristic', 'label' => 'characteristic or value',
			'search' => ['characteristic_value', 'characteristic_alias'], 'filters' => ['characteristic_parent_id' => 'int'],
			'order' => 'characteristic_ordering', 'readonly' => [],
		],
		'orderstatus' => [
			'table' => 'orderstatus', 'pk' => 'orderstatus_id', 'class' => 'orderstatus', 'acl' => 'orderstatus', 'label' => 'order status',
			'search' => ['orderstatus_name', 'orderstatus_namekey'], 'filters' => ['orderstatus_published' => 'int'],
			'order' => 'orderstatus_ordering', 'readonly' => [], 'delete_action' => 'manage',
		],
		'vote' => [
			'table' => 'vote', 'pk' => 'vote_id', 'class' => 'vote', 'acl' => 'vote', 'label' => 'review or vote',
			'search' => ['vote_comment', 'vote_pseudo'],
			'filters' => ['vote_published' => 'int', 'vote_ref_id' => 'int', 'vote_type' => 'string', 'vote_user_id' => 'int'],
			'order' => 'vote_date', 'dir' => 'DESC', 'readonly' => ['vote_ip', 'vote_useful'], 'personal' => ['vote_email', 'vote_ip'],
		],
		'field' => [
			'table' => 'field', 'pk' => 'field_id', 'class' => 'field', 'acl' => 'field', 'admin' => true, 'label' => 'custom field',
			'search' => ['field_realname', 'field_namekey'],
			'filters' => ['field_table' => 'string', 'field_published' => 'int', 'field_type' => 'string'],
			'order' => 'field_ordering', 'readonly' => ['field_core'],
		],
		'address' => [
			'table' => 'address', 'pk' => 'address_id', 'class' => 'address', 'acl' => 'user', 'label' => 'customer address',
			'search' => ['address_firstname', 'address_lastname', 'address_company', 'address_city', 'address_post_code', 'address_street'],
			'filters' => ['address_user_id' => 'int', 'address_type' => 'string', 'address_published' => 'int', 'address_default' => 'int'],
			'order' => 'address_id', 'dir' => 'DESC', 'readonly' => [], 'delete_one' => true,
			'delete_note' => 'HikaShop does not delete an address an order uses: it unpublishes it instead (address_published 0), so orders keep their address.',
		],
		'withdrawal' => [
			'table' => 'withdrawal', 'pk' => 'withdrawal_id', 'class' => 'withdrawal', 'acl' => 'withdrawal', 'label' => 'withdrawal request',
			'search' => ['withdrawal_reason', 'withdrawal_note'],
			'filters' => ['withdrawal_status' => 'string', 'withdrawal_order_id' => 'int'],
			'order' => 'withdrawal_created', 'dir' => 'DESC', 'readonly' => ['withdrawal_created', 'withdrawal_modified', 'withdrawal_stock_returned'],
		],
		'plugin' => [
			'table' => 'plugin', 'pk' => 'plugin_id', 'class' => 'plugin', 'acl' => 'plugins', 'label' => 'HikaShop plugin instance',
			'search' => ['plugin_name', 'plugin_type'], 'filters' => ['plugin_type' => 'string', 'plugin_published' => 'int'],
			'order' => 'plugin_ordering', 'params' => 'plugin_params', 'readonly' => [], 'admin_write' => true,
		],
		'massaction' => [
			'table' => 'massaction', 'pk' => 'massaction_id', 'class' => 'massaction', 'acl' => 'massaction', 'admin' => true, 'label' => 'mass action',
			'search' => ['massaction_name', 'massaction_description'],
			'filters' => ['massaction_published' => 'int', 'massaction_table' => 'string'],
			'order' => 'massaction_id', 'readonly' => ['massaction_lasttime'], 'reveal' => true,
		],
	];

	protected function hkEntity(string $key): array
	{
		if (!isset(self::$hkEntities[$key])) {
			throw new \LogicException('Unknown HikaShop record type ' . $key);
		}

		return self::$hkEntities[$key] + ['dir' => 'ASC', 'readonly' => [], 'personal' => [], 'auto_namekey' => null, 'admin' => false, 'admin_write' => false, 'params' => null, 'pk_string' => false, 'delete_action' => 'delete', 'level' => 0, 'delete_one' => false, 'delete_note' => null, 'reveal' => false];
	}

	protected function hkListSchema(string $key): array
	{
		$e     = $this->hkEntity($key);
		$props = [
			'search' => ['type' => 'string', 'description' => 'Text to look for in: ' . implode(', ', $e['search']) . '.'],
			'ids'    => ['type' => 'array', 'items' => ['type' => $e['pk_string'] ? 'string' : 'integer'], 'description' => 'Only these ' . $e['pk'] . ' values (at most 200).'],
			'filters' => [
				'type'                 => 'object',
				'description'          => 'Exact-match filters. Allowed keys: ' . ($e['filters'] ? implode(', ', array_keys($e['filters'])) : '(none)') . '.',
				'additionalProperties' => true,
			],
			'order_by' => ['type' => 'string', 'description' => 'Column to sort by (any column of #__hikashop_' . $e['table'] . '; default ' . $e['order'] . ').'],
			'order_dir' => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
		] + $this->hkPagingSchema();

		if ($e['params'] || $e['reveal']) {
			$props['reveal'] = ['type' => 'boolean', 'description' => 'Show secret settings in full (needs core.admin on HikaShop). Default: masked.'];
		}

		return ['type' => 'object', 'properties' => $props, 'additionalProperties' => false];
	}

	protected function hkGetSchema(string $key): array
	{
		$e     = $this->hkEntity($key);
		$props = ['id' => ['type' => $e['pk_string'] ? 'string' : 'integer', 'description' => 'The ' . $e['pk'] . '.']];

		if ($e['params'] || $e['reveal']) {
			$props['reveal'] = ['type' => 'boolean', 'description' => 'Show secret settings in full (needs core.admin on HikaShop). Default: masked.'];
		}

		return ['type' => 'object', 'properties' => $props, 'required' => ['id'], 'additionalProperties' => false];
	}

	protected function hkSaveSchema(string $key, string $extraHelp = ''): array
	{
		$e     = $this->hkEntity($key);
		$props = [
			'id'   => ['type' => $e['pk_string'] ? 'string' : 'integer', 'description' => 'The ' . $e['pk'] . ' to change. Leave out to create a new ' . $e['label'] . '.'],
			'data' => [
				'type'                 => 'object',
				'description'          => 'Columns of #__hikashop_' . $e['table'] . ' to set (only these change). Use the column names list_/get_ return.'
					. ($e['params'] ? ' Settings go in "' . $e['params'] . '" as an object of keys to change (merged into the current settings; a masked "••••" value is refused).' : '')
					. ($extraHelp !== '' ? ' ' . $extraHelp : ''),
				'additionalProperties' => true,
			],
		];

		return ['type' => 'object', 'properties' => $props, 'required' => ['data'], 'additionalProperties' => false];
	}

	protected function hkDeleteSchema(string $key): array
	{
		$e = $this->hkEntity($key);

		return [
			'type'       => 'object',
			'properties' => [
				'ids' => ['type' => 'array', 'items' => ['type' => $e['pk_string'] ? 'string' : 'integer'], 'description' => 'The ' . $e['pk'] . ' values to delete (at most 50). There is no undo.'],
			],
			'required'             => ['ids'],
			'additionalProperties' => false,
		];
	}

	/** One output row: params decoded and masked, personal columns dropped for accounts that may not manage users. */
	protected function hkFormatRow(string $key, array $row, User $actor, bool $reveal = false): array
	{
		$e = $this->hkEntity($key);

		if ($e['params'] && isset($row[$e['params']])) {
			// HikaShop plugin instances (#__hikashop_plugin) belong to the "hikashop" plugin group.
			$extra = \in_array($key, ['payment', 'shipping', 'plugin'], true)
				? $this->hkPluginSecretKeys($key === 'plugin' ? '' : $key, (string) ($row[$key . '_type'] ?? ''))
				: [];
			$row[$e['params']] = $this->hkMaskParams($this->hkDecodeParams($row[$e['params']]), $reveal, $extra);
		}

		// A mass action's triggers / filters / actions: decoded, with secret-looking settings (HTTP keys…) masked.
		if ($key === 'massaction') {
			foreach (['massaction_triggers', 'massaction_filters', 'massaction_actions'] as $col) {
				if (isset($row[$col]) && \is_string($row[$col])) {
					$decoded   = $this->hkDecodeParams($row[$col]);
					$row[$col] = \is_array($decoded) || \is_object($decoded)
						? $this->hkMaskParams(json_decode((string) json_encode($decoded), true), $reveal)
						: [];
				}
			}
		}

		foreach ($row as $col => $v) {
			if ($col !== $e['params'] && $this->hkIsSecretKey((string) $col) && $v !== '' && $v !== null && !$reveal) {
				$row[$col] = $this->hkMask($v);
			}
		}

		if ($e['personal'] !== [] && !$actor->authorise('core.manage', 'com_users')) {
			foreach ($e['personal'] as $col) {
				unset($row[$col]);
			}
		}

		return $row;
	}

	protected function hkGenericList(string $key, array $a, User $actor): ToolResult
	{
		$e = $this->hkEntity($key);
		$this->refuseUnknownArguments($a);

		return $this->hkExec($actor, $e['acl'], 'view', function () use ($key, $e, $a, $actor): array {
			$reveal = $e['params'] || $e['reveal'] ? $this->hkMayReveal($a, $actor) : false;
			$this->hkRevealSuperUserOnly($key, $reveal, $actor);
			$cols   = $this->hkColumns($e['table']);
			$db     = $this->db;
			$q      = $db->getQuery(true)->from($db->quoteName('#__hikashop_' . $e['table']));

			if (!empty($a['search'])) {
				$like = $db->quote($this->hkLike((string) $a['search']));
				$q->where('(' . implode(' OR ', array_map(static fn ($c) => $db->quoteName($c) . ' LIKE ' . $like, $e['search'])) . ')');
			}

			if (!empty($a['ids'])) {
				$ids = (array) $a['ids'];

				if (\count($ids) > 200) {
					throw new \InvalidArgumentException('ids: at most 200.');
				}

				$q->where($db->quoteName($e['pk']) . ' IN (' . implode(',', array_map($e['pk_string'] ? [$db, 'quote'] : 'intval', $ids)) . ')');
			}

			foreach ((array) ($a['filters'] ?? []) as $col => $val) {
				if (!isset($e['filters'][$col])) {
					throw new \InvalidArgumentException('filters: "' . $col . '" is not a filter here. Allowed: ' . ($e['filters'] ? implode(', ', array_keys($e['filters'])) : '(none)') . '.');
				}

				$q->where($db->quoteName($col) . ' = ' . ($e['filters'][$col] === 'int' ? (int) $val : $db->quote((string) $val)));
			}

			$total = (int) $db->setQuery((clone $q)->select('COUNT(*)'))->loadResult();

			$orderBy = (string) ($a['order_by'] ?? $e['order']);

			if (!isset($cols[$orderBy])) {
				throw new \InvalidArgumentException('order_by: "' . $orderBy . '" is not a column of #__hikashop_' . $e['table'] . '.');
			}

			// Sorting on a masked column tells its value one comparison at a time.
			if (!$reveal && ($orderBy === $e['params'] || $this->hkIsSecretKey($orderBy))) {
				throw new \InvalidArgumentException('order_by: ' . $orderBy . ' holds secrets, so it is not sortable' . ($e['params'] ? ' (unless reveal: true with core.admin)' : '') . '.');
			}

			if (\in_array($orderBy, $e['personal'], true) && !$actor->authorise('core.manage', 'com_users')) {
				throw new \InvalidArgumentException('order_by: ' . $orderBy . ' is personal data, shown only to accounts that may manage users.');
			}

			$dir = strtoupper((string) ($a['order_dir'] ?? $e['dir'])) === 'DESC' ? 'DESC' : 'ASC';
			$q->select('*')->order($db->quoteName($orderBy) . ' ' . $dir);

			$rows = $db->setQuery($q, $this->hkOffset($a), $this->hkLimit($a))->loadAssocList() ?: [];

			return [
				'total'  => $total,
				'count'  => \count($rows),
				'offset' => $this->hkOffset($a),
				'items'  => array_map(fn ($r) => $this->hkFormatRow($key, $r, $actor, $reveal), $rows),
			];
		}, $e['admin']);
	}

	protected function hkGenericGet(string $key, array $a, User $actor, ?callable $extra = null): ToolResult
	{
		$e = $this->hkEntity($key);
		$this->refuseUnknownArguments($a);

		return $this->hkExec($actor, $e['acl'], 'view', function () use ($key, $e, $a, $actor, $extra): array {
			$reveal = $e['params'] || $e['reveal'] ? $this->hkMayReveal($a, $actor) : false;
			$this->hkRevealSuperUserOnly($key, $reveal, $actor);
			$row    = $this->hkLoadRow($key, $a['id'] ?? null);

			if ($row === null) {
				return ['ok' => false, 'error' => 'No ' . $e['label'] . ' with ' . $e['pk'] . ' ' . json_encode($a['id'] ?? null) . '.'];
			}

			$out = ['item' => $this->hkFormatRow($key, $row, $actor, $reveal)];

			if ($extra !== null) {
				$out += $extra($row);
			}

			return $out;
		}, $e['admin']);
	}

	protected function hkLoadRow(string $key, mixed $id): ?array
	{
		$e = $this->hkEntity($key);

		if ($id === null || $id === '' || (!$e['pk_string'] && (int) $id <= 0)) {
			throw new \InvalidArgumentException('id: give the ' . $e['pk'] . '.');
		}

		$db  = $this->db;
		$row = $db->setQuery(
			$db->getQuery(true)->select('*')->from($db->quoteName('#__hikashop_' . $e['table']))
				->where($db->quoteName($e['pk']) . ' = ' . ($e['pk_string'] ? $db->quote((string) $id) : (int) $id)),
			0,
			1
		)->loadAssoc();

		return $row ?: null;
	}

	/**
	 * Create or change one record through HikaShop's own class->save(), so
	 * HikaShop's checks and plugins run. Only the columns given change.
	 *
	 * @param callable(object,array|null):(string|null) $prepare optional extra checks; return an error text to refuse
	 */
	protected function hkGenericSave(string $key, array $a, User $actor, ?callable $prepare = null): ToolResult
	{
		$e = $this->hkEntity($key);
		$this->refuseUnknownArguments($a);

		return $this->hkExec($actor, $e['acl'], 'manage', function () use ($key, $e, $a, $actor, $prepare): array {
			$data = $a['data'] ?? null;

			if (!\is_array($data) || $data === []) {
				return ['ok' => false, 'error' => 'data must be an object with at least one column to set. Nothing was saved.'];
			}

			$cols   = $this->hkColumns($e['table']);
			$isNew  = !isset($a['id']) || $a['id'] === '' || $a['id'] === null;
			$before = $isNew ? null : $this->hkLoadRow($key, $a['id']);

			if (!$isNew && $before === null) {
				return ['ok' => false, 'error' => 'No ' . $e['label'] . ' with ' . $e['pk'] . ' ' . json_encode($a['id']) . '. Nothing was saved.'];
			}

			$obj = new \stdClass();

			foreach ($data as $col => $val) {
				$col = (string) $col;

				if (!isset($cols[$col])) {
					return ['ok' => false, 'error' => '"' . $col . '" is not a column of #__hikashop_' . $e['table'] . '. Nothing was saved.', 'columns' => array_keys($cols)];
				}

				if ($col === $e['pk'] && !$e['pk_string']) {
					return ['ok' => false, 'error' => 'Pass the id as "id", not inside data. Nothing was saved.'];
				}

				if (\in_array($col, $e['readonly'], true)) {
					return ['ok' => false, 'error' => $col . ' is kept up to date by HikaShop itself and is not set by hand. Nothing was saved.'];
				}

				if ($col === $e['params']) {
					$current = $before !== null ? $this->hkDecodeParams($before[$col] ?? '') : null;
					$merged  = \is_object($current) ? clone $current : (object) (\is_array($current) ? $current : []);

					if (!\is_array($val)) {
						return ['ok' => false, 'error' => $col . ' must be an object of settings to change. Nothing was saved.'];
					}

					foreach ($val as $pk => $pv) {
						if ($this->hkIsMasked($pv)) {
							return ['ok' => false, 'error' => $col . '.' . $pk . ' is a masked value ("••••"); send the real value or leave the key out. Nothing was saved.'];
						}

						$merged->$pk = $this->hkCleanParam((string) $pk, $pv);
					}

					$obj->$col = $merged;
					continue;
				}

				if ($this->hkIsMasked($val)) {
					return ['ok' => false, 'error' => $col . ' is a masked value ("••••"); send the real value or leave it out. Nothing was saved.'];
				}

				// An image column holds a file name in HikaShop's upload folder, never a path.
				if (str_ends_with($col, '_image') && \is_string($val) && $val !== '' && ($val !== basename(str_replace('\\', '/', $val)) || str_starts_with($val, '.'))) {
					return ['ok' => false, 'error' => $col . ' must be a file name in HikaShop\'s upload folder, without a path. Nothing was saved.'];
				}

				try {
					// The currency's locale and a custom field's options: only the keys given change, as for params.
					if ($before !== null && \in_array($e['table'] . '.' . $col, ['currency.currency_locale', 'field.field_options'], true)) {
						$current = $this->hkDecodeParams($before[$col] ?? '');
						$given   = \is_string($val) ? $this->hkDecodeParams($val) : $val;

						if ((\is_array($current) || \is_object($current)) && (\is_array($given) || \is_object($given))) {
							$val = array_merge((array) $current, (array) $given);
						}
					}

					// The named lists sent as one string ("visa,mastercard", ",individual,") get the same checks as a list.
					if (\is_string($val) && \in_array($e['table'] . '.' . $col, ['payment.payment_images', 'shipping.shipping_images', 'payment.payment_shipping_methods', 'taxation.taxation_type'], true)) {
						$val = array_values(array_filter(array_map('trim', preg_split('/[,\r\n]+/', $val)), 'strlen'));
					}

					$obj->$col = \is_array($val) || \is_object($val) ? $this->hkCleanList($e['table'], $col, (array) $val) : $this->hkCleanValue($e['table'], $col, $val);
				} catch (\InvalidArgumentException $ex) {
					return ['ok' => false, 'error' => $ex->getMessage() . ' Nothing was saved.'];
				}
			}

			// HikaShop's save() reads a given namekey on a new record as "update the record with this
			// name" (helpers/helper.php hikashopClass::save()), so nothing would be created.
			if ($isNew && $e['auto_namekey'] && isset($obj->{$e['auto_namekey']})) {
				return ['ok' => false, 'error' => 'Leave ' . $e['auto_namekey'] . ' out when creating a ' . $e['label'] . ': HikaShop makes it (with a given one its save changes the existing record of that name instead). You can change it afterwards. Nothing was saved.'];
			}

			// A record keyed by its name (tax rates): a new one with a name that exists would overwrite it.
			if ($isNew && $e['pk_string'] && isset($obj->{$e['pk']}) && $this->hkLoadRow($key, (string) $obj->{$e['pk']}) !== null) {
				return ['ok' => false, 'error' => 'A ' . $e['label'] . ' named "' . $obj->{$e['pk']} . '" already exists: change it with id "' . $obj->{$e['pk']} . '", or pick another name. Nothing was saved.'];
			}

			if (!$isNew) {
				$pk       = $e['pk'];
				$obj->$pk = $e['pk_string'] ? (string) $a['id'] : (int) $a['id'];
			}

			if ($prepare !== null) {
				$err = $prepare($obj, $before);

				if (\is_string($err) && $err !== '') {
					return ['ok' => false, 'error' => $err . ' Nothing was saved.'];
				}
			}

			$class  = $this->hkClass($e['class']);
			$status = $class->save($obj);

			if ($status === false || $status === null || $status === 0) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the ' . $e['label'] . ' (its save() returned false). HikaShop inserts with INSERT IGNORE, so a value that must be unique (a code or namekey) that already exists fails without a message; otherwise see hikashop_messages.'];
			}

			$id    = $e['pk_string'] ? (string) ($obj->{$e['pk']} ?? $a['id'] ?? $status) : (int) (\is_numeric($status) && (int) $status > 0 ? $status : ($obj->{$e['pk']} ?? 0));
			$after = $this->hkLoadRow($key, $id);

			return [
				'ok'      => $after !== null,
				'created' => $isNew,
				'id'      => $id,
				'item'    => $after !== null ? $this->hkFormatRow($key, $after, $actor) : null,
			];
		}, $e['admin'] || $e['admin_write']);
	}

	/**
	 * class.address delete() bug (6.8.4): after deleting a default address it makes
	 * MIN(address_id) of the customer's other published addresses of that type the
	 * default; with none left MIN is NULL, it saves address_id 0 and so INSERTs an
	 * empty row (address_user_id 0). Clearing the flag first, only when no other
	 * address would take it over, skips that step. class.user delete() goes the
	 * same way, one address at a time.
	 */
	protected function hkAddressDropLastDefault(int $addressId): void
	{
		$db  = $this->db;
		$row = $db->setQuery('SELECT address_user_id, address_type, address_default FROM #__hikashop_address WHERE address_id = ' . $addressId)->loadObject();

		if (!$row || empty($row->address_default)) {
			return;
		}

		$others = (int) $db->setQuery(
			'SELECT COUNT(*) FROM #__hikashop_address WHERE address_user_id = ' . (int) $row->address_user_id
			. ' AND address_published = 1 AND address_type = ' . $db->quote((string) $row->address_type) . ' AND address_id <> ' . $addressId
		)->loadResult();

		if ($others === 0) {
			$db->setQuery('UPDATE #__hikashop_address SET address_default = 0 WHERE address_id = ' . $addressId)->execute();
		}
	}

	/** Delete through HikaShop's own class->delete(), then check the rows are gone. */
	protected function hkGenericDelete(string $key, array $a, User $actor, ?callable $guard = null): ToolResult
	{
		$e = $this->hkEntity($key);
		$this->refuseUnknownArguments($a);

		return $this->hkExec($actor, $e['acl'], $e['delete_action'], function () use ($key, $e, $a, $guard): array {
			$ids = array_values(array_unique(array_map($e['pk_string'] ? 'strval' : 'intval', (array) ($a['ids'] ?? []))));
			$ids = array_values(array_filter($ids, static fn ($v) => $v !== '' && $v !== 0));

			if ($ids === [] || \count($ids) > 50) {
				return ['ok' => false, 'error' => 'ids: list 1 to 50 ' . $e['pk'] . ' values. Nothing was deleted.'];
			}

			$found = [];

			foreach ($ids as $id) {
				if ($this->hkLoadRow($key, $id) !== null) {
					$found[] = $id;
				}
			}

			if ($found === []) {
				return ['ok' => false, 'error' => 'None of those ' . $e['label'] . ' ids exist. Nothing was deleted.'];
			}

			if ($guard !== null) {
				$err = $guard($found);

				if (\is_string($err) && $err !== '') {
					return ['ok' => false, 'error' => $err . ' Nothing was deleted.'];
				}
			}

			$class = $this->hkClass($e['class']);

			if ($e['delete_one']) {
				// This class's delete() takes ONE id and casts it with (int): an array
				// would become 1 and delete record 1 (class.address). One at a time.
				foreach ($found as $one) {
					if ($key === 'address') {
						$this->hkAddressDropLastDefault((int) $one);
					}

					$single = $one;
					$class->delete($single);
				}
			} else {
				$copy = $found;
				$class->delete($copy);
			}

			$gone = [];
			$kept = [];

			foreach ($found as $id) {
				if ($this->hkLoadRow($key, $id) === null) {
					$gone[] = $id;
				} else {
					$kept[] = $id;
				}
			}

			return [
				'ok'          => $kept === [],
				'deleted'     => $gone,
				'not_deleted' => $kept,
				'missing'     => array_values(array_diff($ids, $found)),
			] + ($kept !== [] && $e['delete_note'] ? ['note' => $e['delete_note']] : []);
		}, $e['admin'] || $e['admin_write']);
	}
}
