<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

/**
 * Shared helpers for cs-release-manager MCP tools.
 *
 * Every release_manager_* tool starts by confirming com_csreleasemanager is installed
 * AND enabled before doing anything else. Without that check, tools throw
 * unhelpful class-not-found errors when the add-on is installed on a site
 * that doesn't run cs-release-manager. It then applies Release Manager's own
 * permissions to the account the AI acts for, as its admin screens do.
 */
trait ReleaseManagerTrait
{
	/**
	 * Returns null if cs-release-manager is available and the account has
	 * core.manage plus every action passed, or a ToolResult::error the calling
	 * tool can return verbatim.
	 */
	private function requireReleaseManager(User $actor, string ...$actions): ?ToolResult
	{
		if (!ComponentHelper::isEnabled('com_csreleasemanager')) {
			return ToolResult::error(
				'cs-release-manager (com_csreleasemanager) is not installed or not enabled on '
				. 'this site. The csmcpforjreleasemanager add-on tools only work on sites running '
				. 'cs-release-manager.'
			);
		}

		$labels = [
			'core.manage'     => 'Access Administration Interface',
			'core.create'     => 'Create',
			'core.edit'       => 'Edit',
			'core.edit.state' => 'Edit State',
			'core.delete'     => 'Delete',
			'core.admin'      => 'Configure ACL & Options',
		];

		foreach (array_unique(array_merge(['core.manage'], array_filter($actions))) as $required) {
			if (!$actor->authorise($required, 'com_csreleasemanager')) {
				return ToolResult::error('Refused: the Joomla account this AI app acts for does not have Release Manager\'s "' . $labels[$required] . '" permission (' . $required . '). '
					. 'MCP for J never lets the AI do more than that account could do in Release Manager itself. A Super User can grant it in Release Manager\'s Options, on the Permissions tab.');
			}
		}

		return null;
	}

	/**
	 * Rate limit bypasses (cs-release-manager#5) arrived in Release Manager
	 * 1.18.0. Returns null when this site's Release Manager has them, or an
	 * error saying it needs updating. Booting the component registers its
	 * namespace, so the helper class can be found.
	 */
	private function requireBypassSupport(): ?ToolResult
	{
		\Joomla\CMS\Factory::getApplication()->bootComponent('com_csreleasemanager');

		$helper = '\\Cybersalt\\Component\\CsReleaseManager\\Administrator\\Helper\\RateLimitHelper';
		$tables = array_map('strtolower', $this->db->getTableList());

		if (!method_exists($helper, 'setBypass') || !\in_array(strtolower($this->db->replacePrefix('#__csrm_rate_limit_bypasses')), $tables, true)) {
			return ToolResult::error('This site\'s Release Manager has no rate limit bypasses yet. They arrived in Release Manager 1.18.0: update Release Manager first.');
		}

		return null;
	}

	/**
	 * Boots cs-release-manager and returns an Administrator model for one of
	 * its data types (Package, Packageversion, etc.) with request coupling
	 * disabled.
	 */
	private function csrmModel(string $name): object
	{
		$component = \Joomla\CMS\Factory::getApplication()->bootComponent('com_csreleasemanager');
		return $component->getMVCFactory()->createModel($name, 'Administrator', ['ignore_request' => true]);
	}

	/**
	 * SHA-256 of a version's zip as it sits in the package's downloads folder,
	 * /media/com_csreleasemanager/downloads/{extension_element}/{filename}.
	 *
	 * PackageversionModel::save() only hashes a file on its own upload,
	 * "existing file" and external-URL branches. A save that just names the
	 * filename (which is all an MCP call can do) stores an empty sha256, and the
	 * update feed then omits <sha256> for that version. So the tools hash the
	 * file themselves.
	 *
	 * @return array{hash: ?string, path: string, error: ?string}
	 */
	private function csrmHashVersionFile(int $packageId, string $filename): array
	{
		$filename = trim($filename);

		if (($error = $this->csrmFilenameError($filename)) !== null) {
			return ['hash' => null, 'path' => '', 'error' => $error];
		}

		$db      = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$element = (string) $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('extension_element'))
				->from($db->quoteName('#__csrm_packages'))
				->where($db->quoteName('id') . ' = ' . $packageId)
		)->loadResult();

		if ($element === '') {
			return ['hash' => null, 'path' => '', 'error' => 'Package ' . $packageId . ' not found, or it has no extension_element, so its downloads folder is unknown.'];
		}

		if ($this->csrmElementError($element) !== null) {
			return ['hash' => null, 'path' => '', 'error' => 'Package ' . $packageId . ' has an extension_element that is not a plain element name, so its downloads folder cannot be used. Fix the package first.'];
		}

		$relative = 'media/com_csreleasemanager/downloads/' . $element . '/' . $filename;
		$path     = JPATH_ROOT . '/' . $relative;

		if (!is_file($path)) {
			return ['hash' => null, 'path' => $relative, 'error' => 'The file is not on the server at ' . $relative . '. Upload it there first (this tool does not upload files), or pass sha256 explicitly.'];
		}

		$hash = hash_file('sha256', $path);

		if ($hash === false) {
			return ['hash' => null, 'path' => $relative, 'error' => 'Could not read ' . $relative . ' to hash it.'];
		}

		return ['hash' => $hash, 'path' => $relative, 'error' => null];
	}

	// -----------------------------------------------------------------------
	// Input checks the admin forms apply (their filters run in the controller,
	// not in the models the tools call, so the tools apply them here)
	// -----------------------------------------------------------------------

	/**
	 * A version's filename is joined onto the package's downloads folder when
	 * the file is served, hashed or deleted, so it must be a bare file name,
	 * in the characters Release Manager's own upload keeps (File::makeSafe()).
	 * Returns null when it is, or the error to show.
	 */
	private function csrmFilenameError(string $filename): ?string
	{
		$filename = trim($filename);

		if ($filename === '' || $filename !== basename(str_replace('\\', '/', $filename)) || str_contains($filename, '..')
			|| !preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._ -]*$/', $filename)) {
			return 'filename must be a bare file name (no folders), got "' . $filename . '".';
		}

		return null;
	}

	/**
	 * extension_element names the package's downloads folder, which Release
	 * Manager moves when the element changes. The admin form only offers
	 * installed extensions; a tool takes any text, so it must be a plain
	 * Joomla element name. Returns null when it is, or the error to show.
	 */
	private function csrmElementError(string $element): ?string
	{
		if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/', $element) || str_contains($element, '..')) {
			return 'extension_element must be a Joomla element name (letters, digits, dot, dash, underscore, e.g. "pkg_stageit"), got "' . $element . '".';
		}

		return null;
	}

	/** The admin forms' default text filter: removes all HTML. */
	private function csrmCleanText(mixed $value): string
	{
		return trim((string) \Joomla\CMS\Filter\InputFilter::getInstance()->clean((string) $value, 'string'));
	}

	/**
	 * The admin forms' filter="safehtml": Joomla's block-list instance, which
	 * removes dangerous tags and attributes but keeps links and formatting.
	 * (The default InputFilter instance is an allow-list with nothing allowed:
	 * it strips every tag.)
	 */
	private function csrmSafeHtml(mixed $value): string
	{
		return (string) \Joomla\CMS\Filter\InputFilter::getInstance(
			[],
			[],
			\Joomla\CMS\Filter\InputFilter::ONLY_BLOCK_DEFINED_TAGS,
			\Joomla\CMS\Filter\InputFilter::ONLY_BLOCK_DEFINED_ATTRIBUTES
		)->clean((string) $value, 'html');
	}

	/** null when $url is empty or an http(s) URL of at most 500 characters, else the error. */
	private function csrmUrlError(string $field, string $url): ?string
	{
		if ($url !== '' && (filter_var($url, FILTER_VALIDATE_URL) === false || !preg_match('#^https?://#i', $url))) {
			return $field . ' must be an http(s) URL or an empty string; got "' . $url . '".';
		}

		if (mb_strlen($url) > 500) {
			return $field . ' is longer than 500 characters.';
		}

		return null;
	}

	/**
	 * A blacklist value as Release Manager matches it: BlacklistHelper compares
	 * a domain in lower case (and its parent domains), an IP exactly. The admin
	 * form takes any text, so an entry that can never match goes unnoticed;
	 * the tools only accept a plain host name or an IP address.
	 *
	 * @return array{value: string, error: ?string}
	 */
	private function csrmBlacklistValue(string $type, mixed $value): array
	{
		// Checked as sent, not cleaned first: "<b>x</b>.com" is refused rather than saved as "x.com".
		$value = trim((string) $value);

		if ($type === 'ip') {
			if (filter_var($value, FILTER_VALIDATE_IP) === false) {
				return ['value' => $value, 'error' => 'value must be an IPv4 or IPv6 address for type "ip", got "' . $this->csrmCleanText($value) . '".'];
			}

			// A private, loopback or reserved address is usually this server's own proxy or
			// load balancer as Release Manager sees it: blocking it would block every customer.
			if (filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
				return ['value' => $value, 'error' => $value . ' is a private, loopback or reserved address. Behind a proxy or load balancer that is how every customer looks to Release Manager, so it is refused. Block it in Release Manager\'s own Blacklist screen if you really mean it.'];
			}

			// Release Manager compares the visitor's address exactly, in PHP's short form,
			// so an IPv6 address typed in full would be listed as active and never match.
			return ['value' => (string) inet_ntop((string) inet_pton($value)), 'error' => null];
		}

		$value = strtolower(rtrim($value, '.'));

		// The last label (the top-level domain) needs a letter, so an IP address can't pass as a domain.
		if (mb_strlen($value) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $value)) {
			return ['value' => $value, 'error' => 'value must be a plain domain name for type "domain", such as "example.com" (no http://, path or port), got "' . $this->csrmCleanText($value) . '". '
				. 'A domain also blocks its subdomains.'];
		}

		// Release Manager also blocks every subdomain, so "com" or "co.uk" would block whole countries of customers.
		$labels = explode('.', $value);

		// Two labels under a country code ("co.uk", "com.au") are a public suffix; "me.com" is a site.
		if (\count($labels) < 2 || (\count($labels) === 2 && \strlen($labels[1]) === 2 && \in_array($labels[0], ['co', 'com', 'net', 'org', 'gov', 'edu', 'ac', 'or', 'ne', 'go', 'gob', 'nic', 'mil', 'ltd', 'plc', 'me', 'biz', 'info', 'nom', 'sch'], true))) {
			return ['value' => $value, 'error' => '"' . $value . '" is a top-level domain or a public suffix. Release Manager blocks every domain under it, so it is refused: give a single site\'s domain, such as "example.com".'];
		}

		return ['value' => $value, 'error' => null];
	}

	/**
	 * How many installations an active blacklist entry would shut out: the
	 * domain and its subdomains, or every installation last seen from the IP.
	 */
	private function csrmBlacklistReach(string $type, string $value): int
	{
		$q = $this->db->getQuery(true)->select('COUNT(*)')->from($this->db->quoteName('#__csrm_installations'));

		if ($type === 'ip') {
			$q->where($this->db->quoteName('ip_address') . ' = ' . $this->db->quote($value));
		} else {
			$q->where('(' . $this->db->quoteName('domain') . ' = ' . $this->db->quote($value)
				. ' OR ' . $this->db->quoteName('domain') . ' LIKE ' . $this->db->quote('%.' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value)) . ')');
		}

		return (int) $this->db->setQuery($q)->loadResult();
	}

	/** A model's error text for the client: server paths and the real table prefix hidden, as MCP for J does for its own errors. */
	private function csrmModelError(mixed $error): string
	{
		$text  = (string) ($error ?: 'unknown error');
		$class = '\\Cybersalt\\Component\\Csmcpforj\\Administrator\\MCP\\ErrorText';

		return method_exists($class, 'clean') ? $class::clean($text) : $text;
	}

	/** One blacklist row as the tools return it. */
	private function csrmBlacklistRow(int $id): ?array
	{
		$row = $this->db->setQuery(
			$this->db->getQuery(true)
				->select($this->db->quoteName(['id', 'type', 'value', 'reason', 'state', 'created', 'created_by']))
				->from($this->db->quoteName('#__csrm_blacklist'))
				->where($this->db->quoteName('id') . ' = ' . $id)
		)->loadAssoc();

		if (!$row) {
			return null;
		}

		$row['id']         = (int) $row['id'];
		$row['state']      = (int) $row['state'];
		$row['created_by'] = (int) $row['created_by'];
		$row['active']     = $row['state'] === 1;

		return $row;
	}

	/** Release Manager's AccountLinkHelper class name, or null on a Release Manager without the "Link your account" panel. */
	private function csrmAccountLinkHelper(): ?string
	{
		\Joomla\CMS\Factory::getApplication()->bootComponent('com_csreleasemanager');

		$helper = '\\Cybersalt\\Component\\CsReleaseManager\\Administrator\\Helper\\AccountLinkHelper';

		return method_exists($helper, 'read') && method_exists($helper, 'link') ? $helper : null;
	}

	/**
	 * The "Link your account" panel's state as the Dashboard shows it. The
	 * installation id and email hash are never returned: together they are
	 * this store's download key for Release Manager's own updates.
	 *
	 * @return array<string,mixed>
	 */
	private function csrmAccountLinkState(): array
	{
		$helper = $this->csrmAccountLinkHelper();

		if ($helper === null) {
			return ['available' => false, 'note' => 'This Release Manager has no "Link your account" panel yet: update Release Manager.'];
		}

		$account = $helper::read();
		$linked  = $account['installation_id'] !== '' && $account['email_hash'] !== '';
		// The message, title and links are the store's own text: plain text and http(s) links only.
		$url     = fn (string $u): string => $this->csrmUrlError('url', $u) === null ? $u : '';

		return [
			'available'         => true,
			'linked'            => $linked,
			'status'            => $linked ? ($account['status'] ?: 'denied') : 'unlinked',
			'email'             => $account['email'],
			'message'           => $this->csrmCleanText($account['message']),
			'package_title'     => $this->csrmCleanText($account['package_title']),
			'renewal_url'       => $url($account['renewal_url']),
			'signup_url'        => $url($account['signup_url']),
			'last_verified_utc' => $account['last_verified'] > 0 ? gmdate('Y-m-d H:i:s', $account['last_verified']) : null,
		];
	}

	/**
	 * One email template, picked by id or template_key, or the error to show.
	 *
	 * @return array<string,mixed>|string
	 */
	private function csrmEmailTemplate(array $arguments): array|string
	{
		$q = $this->db->getQuery(true)
			->select($this->db->quoteName(['id', 'template_key', 'subject', 'body_html', 'state', 'created', 'modified']))
			->from($this->db->quoteName('#__csrm_email_templates'));

		if (!empty($arguments['id'])) {
			$q->where($this->db->quoteName('id') . ' = ' . (int) $arguments['id']);
			$which = 'id ' . (int) $arguments['id'];
		} elseif (trim((string) ($arguments['template_key'] ?? '')) !== '') {
			$q->where($this->db->quoteName('template_key') . ' = ' . $this->db->quote(trim((string) $arguments['template_key'])));
			$which = 'key "' . trim((string) $arguments['template_key']) . '"';
		} else {
			return 'Give id or template_key (list_release_manager_email_templates lists them).';
		}

		$row = $this->db->setQuery($q)->loadAssoc();

		if (!$row) {
			return 'No email template with ' . $which . '.';
		}

		$row['id']        = (int) $row['id'];
		$row['state']     = (int) $row['state'];
		$row['body_html'] = (string) $row['body_html'];

		return $row;
	}

	/**
	 * Apply the package admin form's filters to the original package fields a
	 * create or update is about to save (only the keys present in $data).
	 *
	 * @param  array<string,mixed> $data
	 * @return array{data: array<string,mixed>, errors: string[]}
	 */
	private function csrmCleanPackageCore(array $data): array
	{
		$errors = [];

		foreach (['title', 'description'] as $field) {
			if (\array_key_exists($field, $data)) {
				$data[$field] = $this->csrmCleanText($data[$field]);
			}
		}

		if (\array_key_exists('title', $data) && $data['title'] === '') {
			$errors[] = 'title cannot be empty.';
		}

		// An alias goes into URLs: the same cleaning Joomla gives every alias.
		if (\array_key_exists('alias', $data) && (string) $data['alias'] !== '') {
			$data['alias'] = \Joomla\CMS\Filter\OutputFilter::stringURLSafe((string) $data['alias']);

			if ($data['alias'] === '') {
				$errors[] = 'alias has no letters or digits left after cleaning; send another or leave it out.';
			}
		}

		if (\array_key_exists('extension_element', $data)) {
			$data['extension_element'] = trim((string) $data['extension_element']);

			if (($elementError = $this->csrmElementError($data['extension_element'])) !== null) {
				$errors[] = $elementError;
			}
		}

		if (\array_key_exists('extension_folder', $data)) {
			$data['extension_folder'] = trim((string) $data['extension_folder']);

			if (!preg_match('/^[A-Za-z0-9_-]{0,100}$/', $data['extension_folder'])) {
				$errors[] = 'extension_folder must be a plugin group name such as "system" (letters, digits, dash, underscore), or empty.';
			}
		}

		if (\array_key_exists('denial_message', $data)) {
			$data['denial_message'] = $this->csrmSafeHtml($data['denial_message']);
		}

		if (\array_key_exists('renewal_url', $data)) {
			$data['renewal_url'] = trim((string) $data['renewal_url']);

			if (($urlError = $this->csrmUrlError('renewal_url', $data['renewal_url'])) !== null) {
				$errors[] = $urlError;
			}
		}

		if (\array_key_exists('user_groups', $data)) {
			$missing = $this->csrmMissingGroups((array) json_decode((string) $data['user_groups'], true));

			if ($missing !== []) {
				$errors[] = 'user_groups: no such user group ' . implode(', ', $missing) . '.';
			}
		}

		return ['data' => $data, 'errors' => $errors];
	}

	/**
	 * Apply the version admin form's filters to the text fields a create or
	 * update is about to save (only the keys present in $data).
	 *
	 * @param  array<string,mixed> $data
	 * @return array{data: array<string,mixed>, errors: string[]}
	 */
	private function csrmCleanVersionFields(array $data): array
	{
		$errors = [];

		foreach (['version', 'min_joomla_version', 'max_joomla_version', 'min_php_version'] as $field) {
			if (\array_key_exists($field, $data)) {
				$data[$field] = $this->csrmCleanText($data[$field]);
			}
		}

		if (\array_key_exists('version', $data) && $data['version'] === '') {
			$errors[] = 'version cannot be empty.';
		}

		if (\array_key_exists('filename', $data)) {
			$data['filename'] = trim((string) $data['filename']);

			if (($filenameError = $this->csrmFilenameError($data['filename'])) !== null) {
				$errors[] = $filenameError;
			}
		}

		if (\array_key_exists('release_notes', $data)) {
			$data['release_notes'] = $this->csrmSafeHtml($data['release_notes']);
		}

		return ['data' => $data, 'errors' => $errors];
	}

	// -----------------------------------------------------------------------
	// Security level on package versions (Release Manager 1.17.0, addons-free#12)
	// -----------------------------------------------------------------------

	/**
	 * The levels of Release Manager's "Security release" list, as Joomla shows
	 * them. A method, not a constant: constants in traits need PHP 8.2.
	 *
	 * @return array<int,string>
	 */
	private static function csrmSecurityLabels(): array
	{
		return [1 => 'Low', 2 => 'Medium', 3 => 'High', 4 => 'Critical'];
	}

	/** The input-schema entry for security, shared by create and update. */
	private function csrmSecuritySchema(): array
	{
		return [
			'type'        => 'integer',
			'enum'        => [0, 1, 2, 3, 4],
			'description' => 'Security release level, Release Manager\'s "Security release" list: 0 = not a security release (clears it), '
				. '1 = Low, 2 = Medium, 3 = High, 4 = Critical. Joomla shows it as a badge on System > Update > Extensions; the update XML '
				. 'sends it as <security>N</security> only for 1 to 4. Needs Release Manager 1.17.0 or later.',
		];
	}

	/**
	 * Check a security argument the way the admin list allows it: 1 to 4 is a
	 * level, and 0, "" or null mean "not a security release". Anything else is
	 * refused. The level is returned as 0 for none, because Table::bind() skips
	 * nulls; PackageversionTable::check() turns 0 into NULL and store() writes it.
	 *
	 * @return array{level: int, error: ?string}
	 */
	private function csrmSecurityLevel(mixed $value): array
	{
		if ($value === null || $value === '' || $value === false) {
			return ['level' => 0, 'error' => null];
		}

		if (\is_int($value) || (\is_string($value) && preg_match('/^\d$/', trim($value)))) {
			$level = (int) $value;

			if ($level >= 0 && $level <= 4) {
				return ['level' => $level, 'error' => null];
			}
		}

		return ['level' => 0, 'error' => 'security must be 0 (not a security release), 1 (Low), 2 (Medium), 3 (High) or 4 (Critical); got ' . json_encode($value) . '.'];
	}

	/** The stored security column of a version as an int 1-4, or null for none. */
	private function csrmStoredSecurity(int $versionId): ?int
	{
		$db    = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$value = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('security'))
				->from($db->quoteName('#__csrm_package_versions'))
				->where($db->quoteName('id') . ' = ' . $versionId)
		)->loadResult();

		return $value === null ? null : (int) $value;
	}

	/** Whether the versions table has a column (security arrived in Release Manager 1.17.0). */
	private function csrmHasVersionColumn(string $column): bool
	{
		$db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

		return isset(array_change_key_case($db->getTableColumns('#__csrm_package_versions'), CASE_LOWER)[strtolower($column)]);
	}

	/**
	 * Adds security (int or null) and security_label to a version row read from
	 * the database. A row from a Release Manager without the column is left alone.
	 *
	 * @param  array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private function csrmWithSecurityLabel(array $row): array
	{
		if (!\array_key_exists('security', $row)) {
			return $row;
		}

		$level                 = $row['security'] === null ? 0 : (int) $row['security'];
		$row['security']       = $level >= 1 && $level <= 4 ? $level : null;
		$row['security_label'] = $row['security'] === null ? 'Not a security release' : self::csrmSecurityLabels()[$level];

		return $row;
	}

	// -----------------------------------------------------------------------
	// Package fields added in Release Manager 1.9-1.13 (addons-free#9)
	// -----------------------------------------------------------------------

	/**
	 * The package columns the create/update tools could not set before 1.12.0.
	 * Each was added by a later Release Manager (signup_url 1.9, catalog_* 1.10,
	 * the rest 1.13), so a site may lack some; csrmPackageFields() checks.
	 * A method, not a constant: constants in traits need PHP 8.2.
	 *
	 * @return string[]
	 */
	private static function csrmPackageFieldNames(): array
	{
		return [
			'relink_hint', 'feed_key', 'successor_package_id',
			'renewable_user_groups', 'renewable_denial_message',
			'group_install_limits', 'license_family', 'install_limit_message',
			'update_xml_url', 'download_url', 'signup_url',
			'catalog_slug', 'catalog_metadata',
		];
	}

	/** The input-schema entries for csrmPackageFieldNames(), shared by create and update. */
	private function csrmPackageFieldsSchema(): array
	{
		$url = static fn (string $what): array => ['type' => 'string', 'description' => $what . ' Empty string clears it. Must be an http(s) URL.'];

		return [
			'relink_hint'              => ['type' => 'string', 'description' => 'Account Link Location: where in the extension a customer enters their email, used in Release Manager\'s messages (e.g. "in Components > StageIt > Automatic Updates"). Plain text.'],
			'feed_key'                 => ['type' => 'string', 'description' => 'Feed key, the public &package= value that picks this package when several share an element (e.g. "stageit6"). Lower-case letters, digits, dot, dash, underscore; must be unique. Empty string clears it.'],
			'successor_package_id'     => ['type' => 'integer', 'description' => 'Successor package id: the next major line, whose latest version is offered in this feed to sites on the Joomla it targets. 0 = none. Must be another existing package.'],
			'renewable_user_groups'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Renewable groups: Joomla user-group ids in the renewal window (denied downloads, offered the renewal). Replaces the list; [] clears it.'],
			'renewable_denial_message' => ['type' => 'string', 'description' => 'Message for members in a renewable group; falls back to denial_message when empty. Safe HTML.'],
			'group_install_limits'     => [
				'type'        => 'array',
				'description' => 'Site limits by group: one row per Joomla user group, the most generous match wins, limit 0 = unlimited. Replaces the list; [] clears it.',
				'items'       => [
					'type'       => 'object',
					'properties' => [
						'group' => ['type' => 'integer', 'description' => 'Joomla user-group id.'],
						'limit' => ['type' => 'integer', 'description' => 'Sites allowed, 0 = unlimited.'],
					],
					'required'             => ['group', 'limit'],
					'additionalProperties' => false,
				],
			],
			'license_family'           => ['type' => 'string', 'description' => 'Licence family: packages with the same family share one pool of install slots (e.g. "stageit"). Lower-case letters, digits, dot, dash, underscore. Empty string clears it.'],
			'install_limit_message'    => ['type' => 'string', 'description' => 'Shown to a site over its install limit; {limit} and {package} are replaced. Safe HTML. Empty string = Release Manager\'s default.'],
			'update_xml_url'           => $url('Update XML URL.'),
			'download_url'             => $url('Direct URL to the package ZIP.'),
			'signup_url'               => $url('Sign-up URL: where non-members are sent to buy (the Sign-Up URL field on Release Manager\'s package screen). When empty, Release Manager uses the Default Sign-Up URL from its Options.'),
			'catalog_slug'             => ['type' => 'string', 'description' => 'Catalog slug: the catalog this package is listed in (e.g. "cs-mcp-for-j"). Empty string takes it out of every catalog.'],
			// A JSON string, not a free-form object: strict clients reject an object schema with no
			// properties, and the admin form edits this as raw JSON text too. An object is accepted as well.
			'catalog_metadata'         => ['type' => 'string', 'description' => 'Catalog metadata as JSON object text, e.g. {"key":"…","short_description":"…","tier":"free","target_extension":"…"}. Replaces the whole object; "" clears it.'],
		];
	}

	/**
	 * Validate and convert the 1.9-1.13 package fields the caller passed, the
	 * way Release Manager's admin form would (its filters only run in the
	 * controller, not in PackageModel::save(), so they are applied here).
	 *
	 * @return array{data: array<string,mixed>, skipped: string[], errors: string[]}
	 */
	private function csrmPackageFields(array $arguments, int $selfId): array
	{
		$db      = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$columns = array_change_key_case($db->getTableColumns('#__csrm_packages'), CASE_LOWER);
		$filter  = \Joomla\CMS\Filter\InputFilter::getInstance();
		$data    = [];
		$skipped = [];
		$errors  = [];

		foreach (self::csrmPackageFieldNames() as $field) {
			if (!array_key_exists($field, $arguments)) {
				continue;
			}

			if (!isset($columns[$field])) {
				$skipped[] = $field;
				continue;
			}

			$value = $arguments[$field];

			switch ($field) {
				case 'relink_hint':
					$data[$field] = mb_substr(trim((string) $filter->clean((string) $value, 'string')), 0, 500);
					break;

				case 'feed_key':
					// PackageLookupHelper::normaliseKey(), which PackageModel::prepareTable() applies.
					$key = (string) preg_replace('/[^a-z0-9._-]/', '', strtolower(trim((string) $value)));

					if (mb_strlen($key) > 64) {
						$errors[] = 'feed_key is longer than 64 characters.';
						break;
					}

					if ($key !== '') {
						$taken = (int) $db->setQuery(
							$db->getQuery(true)
								->select($db->quoteName('id'))
								->from($db->quoteName('#__csrm_packages'))
								->where($db->quoteName('feed_key') . ' = ' . $db->quote($key))
								->where($db->quoteName('id') . ' <> ' . $selfId)
						)->loadResult();

						if ($taken) {
							$errors[] = 'feed_key "' . $key . '" is already used by package ' . $taken . '. Feed keys must be unique.';
							break;
						}
					}

					$data[$field] = $key;
					break;

				case 'license_family':
					$family = (string) preg_replace('/[^a-z0-9._-]/', '', strtolower(trim((string) $value)));

					if (mb_strlen($family) > 64) {
						$errors[] = 'license_family is longer than 64 characters.';
						break;
					}

					$data[$field] = $family;
					break;

				case 'catalog_slug':
					$slug = (string) preg_replace('/[^A-Za-z0-9._-]/', '', trim((string) $value));

					if (mb_strlen($slug) > 64) {
						$errors[] = 'catalog_slug is longer than 64 characters.';
						break;
					}

					$data[$field] = $slug;
					break;

				case 'successor_package_id':
					$successor = (int) $value;

					if ($successor < 0) {
						$errors[] = 'successor_package_id must be 0 (none) or a package id.';
					} elseif ($successor !== 0 && $successor === $selfId) {
						$errors[] = 'successor_package_id cannot be the package itself.';
					} elseif ($successor !== 0 && !$this->csrmPackageExists($successor)) {
						$errors[] = 'successor_package_id ' . $successor . ' is not an existing package.';
					} else {
						$data[$field] = $successor;
					}
					break;

				case 'renewable_user_groups':
					if (!\is_array($value)) {
						$errors[] = 'renewable_user_groups must be an array of user-group ids.';
						break;
					}

					$groups  = array_values(array_unique(array_map('intval', $value)));
					$missing = $this->csrmMissingGroups($groups);

					if ($missing !== []) {
						$errors[] = 'renewable_user_groups: no such user group ' . implode(', ', $missing) . '.';
						break;
					}

					$data[$field] = json_encode($groups);
					break;

				case 'group_install_limits':
					if (!\is_array($value)) {
						$errors[] = 'group_install_limits must be an array of {group, limit} rows.';
						break;
					}

					$rows = [];

					foreach (array_values($value) as $i => $row) {
						if (!\is_array($row) || !isset($row['group']) || !\array_key_exists('limit', $row)) {
							$errors[] = 'group_install_limits[' . $i . '] needs both group and limit.';
							continue;
						}

						if ((int) $row['limit'] < 0) {
							$errors[] = 'group_install_limits[' . $i . '].limit must be 0 (unlimited) or more.';
							continue;
						}

						// Keyed the way the admin form's repeatable subform stores it.
						$rows['group_install_limits' . $i] = ['group' => (int) $row['group'], 'limit' => (int) $row['limit']];
					}

					$missing = $this->csrmMissingGroups(array_column($rows, 'group'));

					if ($missing !== []) {
						$errors[] = 'group_install_limits: no such user group ' . implode(', ', $missing) . '.';
					}

					$data[$field] = json_encode($rows === [] ? [] : $rows);
					break;

				case 'renewable_denial_message':
				case 'install_limit_message':
					// The form's filter="safehtml".
					$data[$field] = $this->csrmSafeHtml($value);
					break;

				case 'update_xml_url':
				case 'download_url':
				case 'signup_url':
					$url = trim((string) $value);

					if (($urlError = $this->csrmUrlError($field, $url)) !== null) {
						$errors[] = $urlError;
					} else {
						$data[$field] = $url;
					}
					break;

				case 'catalog_metadata':
					if (\is_string($value)) {
						$decoded = trim($value) === '' ? [] : json_decode($value, true);

						if (!\is_array($decoded)) {
							$errors[] = 'catalog_metadata must be a JSON object.';
							break;
						}

						$value = $decoded;
					}

					if (!\is_array($value)) {
						$errors[] = 'catalog_metadata must be a JSON object.';
						break;
					}

					// The encoding PackageModel::prepareTable() uses for an array.
					$data[$field] = $value === []
						? ''
						: json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
					break;
			}
		}

		return ['data' => $data, 'skipped' => $skipped, 'errors' => $errors];
	}

	/**
	 * Compare what was stored with what was sent, for the fields a save set.
	 * PackageModel::prepareTable() turns an empty catalog_slug into NULL, which
	 * Table::store() skips, so "clear the slug" is applied directly here.
	 *
	 * @param  array<string,mixed> $sent
	 * @return array{mismatched: array<string,array{sent:mixed,stored:mixed}>, cleared_directly: string[]}
	 */
	private function csrmVerifyPackage(int $id, array $sent): array
	{
		$db  = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$row = (array) $db->setQuery(
			$db->getQuery(true)->select('*')->from($db->quoteName('#__csrm_packages'))->where($db->quoteName('id') . ' = ' . $id)
		)->loadAssoc();

		$cleared = [];

		if (\array_key_exists('catalog_slug', $sent) && $sent['catalog_slug'] === '' && ($row['catalog_slug'] ?? null) !== null) {
			$db->setQuery(
				$db->getQuery(true)
					->update($db->quoteName('#__csrm_packages'))
					->set($db->quoteName('catalog_slug') . ' = NULL')
					->where($db->quoteName('id') . ' = ' . $id)
			)->execute();
			$row['catalog_slug'] = null;
			$cleared[]           = 'catalog_slug';
		}

		$mismatched = [];

		foreach ($sent as $field => $value) {
			if (!\array_key_exists($field, $row)) {
				continue;
			}

			$stored = $row[$field];

			if (\in_array($field, ['renewable_user_groups', 'group_install_limits', 'catalog_metadata', 'user_groups'], true)) {
				$same = json_decode((string) $stored, true) == json_decode((string) $value, true);
			} elseif ($field === 'catalog_slug' && $value === '') {
				$same = $stored === null;
			} else {
				$same = (string) $stored === (string) $value;
			}

			if (!$same) {
				$mismatched[$field] = ['sent' => $value, 'stored' => $stored];
			}
		}

		return ['mismatched' => $mismatched, 'cleared_directly' => $cleared];
	}

	private function csrmHasColumn(string $column): bool
	{
		$db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

		return isset(array_change_key_case($db->getTableColumns('#__csrm_packages'), CASE_LOWER)[strtolower($column)]);
	}

	/** One column of a package row as stored (raw, so JSON stays JSON). */
	private function csrmStoredColumn(int $id, string $column): ?string
	{
		$db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

		$value = $db->setQuery(
			$db->getQuery(true)->select($db->quoteName($column))->from($db->quoteName('#__csrm_packages'))->where($db->quoteName('id') . ' = ' . $id)
		)->loadResult();

		return $value === null ? null : (string) $value;
	}

	private function csrmPackageExists(int $id): bool
	{
		$db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

		return (int) $db->setQuery(
			$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__csrm_packages'))->where($db->quoteName('id') . ' = ' . $id)
		)->loadResult() > 0;
	}

	/**
	 * @param  int[] $groups
	 * @return int[] the ids with no #__usergroups row
	 */
	private function csrmMissingGroups(array $groups): array
	{
		$groups = array_values(array_unique(array_map('intval', $groups)));

		if ($groups === []) {
			return [];
		}

		$db    = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$found = array_map('intval', $db->setQuery(
			$db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__usergroups'))->whereIn($db->quoteName('id'), $groups)
		)->loadColumn() ?: []);

		return array_values(array_diff($groups, $found));
	}

	/**
	 * The sha256 currently stored on a version row, read straight from the table.
	 */
	private function csrmStoredSha256(int $versionId): string
	{
		$db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

		return (string) $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('sha256'))
				->from($db->quoteName('#__csrm_package_versions'))
				->where($db->quoteName('id') . ' = ' . $versionId)
		)->loadResult();
	}

	/**
	 * This add-on's own tool areas: "releasemanager_" + the folder under Tools\
	 * (installations, packages...). The activity-log tool sits directly in
	 * Tools\, where MCP for J would use its class name as the category.
	 */
	public function getCategory(): string
	{
		if (str_ends_with(static::class, '\\Tools\\ListReleaseManagerActivityLogTool')) {
			return 'releasemanager_activity_log';
		}

		return 'releasemanager_' . parent::getCategory();
	}
}
