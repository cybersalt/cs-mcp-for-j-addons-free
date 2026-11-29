<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Files;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * Write a file inside a VMT/ET template. The highest-risk tool here, and the
 * one that makes fleet override patching automatable.
 *
 * ---------------------------------------------------------------------------
 * WHY .php WRITES ARE OPT-IN PER CALL
 * ---------------------------------------------------------------------------
 *
 * Core cs-mcp-for-j denylists `.php` for writes
 * (TemplateFilePathTrait.php:151-158) and its reasoning is sound: a template
 * file that executes is RCE if a token leaks or an argument is malformed. That
 * posture is not weakened here. Instead there is a separate, narrower gate:
 *
 *   - `.php` writes require `allow_php: true` on every single call. It is not
 *     a setting, it cannot be left on, and there is no way to make it sticky.
 *   - The template must be one of ours. A general .php writer scoped to any
 *     template folder would be a different and much worse tool.
 *   - An existing `.php` file is always backed up first. `backup:false` is
 *     ignored for PHP.
 *
 * The realistic failure is not an attacker; it is a bad override white-screening
 * a storefront at 3am. A syntax check runs before the write when the host
 * allows it, and the backup path is returned so the revert is one file copy.
 *
 * ---------------------------------------------------------------------------
 * WHAT THIS DOES NOT PROTECT YOU FROM
 * ---------------------------------------------------------------------------
 *
 * Reinstalling or updating the template through Joomla overwrites everything
 * written here. These are vendor files, not custom ones — that is the nature
 * of patching an override in place, and it is why the fleet workflow re-applies
 * patches after every template release.
 */
final class WriteTemplateFileTool extends AbstractTool
{
	use VmtetBootTrait;

	/** Mode for a newly created file when there is no existing one to copy. */
	private const NEW_FILE_MODE = 0644;

	/** Extensions writable without `allow_php`. */
	private const SAFE_EXTENSIONS = [
		'css', 'js', 'mjs', 'scss', 'sass', 'less',
		'json', 'map', 'svg', 'txt', 'md', 'ini', 'html',
	];

	public function getName(): string { return 'write_vmtet_template_file'; }

	public function getDescription(): string
	{
		return 'Create or overwrite a file inside a VMT/ET template at templates/<element>/<path>. '
			. 'WRITING .php REQUIRES allow_php:true ON EVERY CALL. A bad VirtueMart override white-screens '
			. 'a live storefront — there is no staging step between this write and the shop being down. '
			. 'The flag is per-call by design: it cannot be enabled once and forgotten. '
			. 'THIS EXISTS BECAUSE core cs-mcp-for-j\'s write_template_file cannot do it two ways over. It '
			. 'resolves under media/templates/<client>/<template>/ (TemplateFilePathTrait.php:161-165), '
			. 'which does not exist for a legacy-path template, and it denylists .php outright '
			. '(TemplateFilePathTrait.php:151-158) — and every VirtueMart override in a VMT template is '
			. '.php. That denylist is well-reasoned and is NOT weakened here; this is a separate, narrower '
			. 'gate scoped to our own templates. '
			. 'Any existing .php file is backed up to <path>.<timestamp>.bak before being replaced, and '
			. 'the backup path is returned. backup:false is ignored for .php. PHP content is syntax-'
			. 'checked before writing where the host permits it, and a syntax error is refused. '
			. 'Writes atomically (temp file in the same directory, then rename) and preserves the existing '
			. 'file mode. Set create_dirs:true to create missing parent folders. Text content only. '
			. 'Note that reinstalling or updating the template through Joomla overwrites anything written '
			. 'here — these are vendor files, so a patch must be re-applied after every template release.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['element', 'path', 'content'],
			'properties' => [
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/, e.g. "qstore".',
				],
				'path' => [
					'type'        => 'string',
					'description' => 'File path relative to the template root, e.g. '
						. '"html/com_virtuemart/user/edit_address.php".',
				],
				'content' => [
					'type'        => 'string',
					'description' => 'Full new contents. The file is replaced, not appended to.',
				],
				'allow_php' => [
					'type'        => 'boolean',
					'description' => 'REQUIRED to write any .php file. Must be passed on every call — it '
						. 'is not a persistent setting. A malformed override takes the storefront down '
						. 'with no staging step in between.',
				],
				'create_dirs' => [
					'type'        => 'boolean',
					'description' => 'Create missing parent folders under the template root. Default false.',
				],
				'backup' => [
					'type'        => 'boolean',
					'description' => 'Back up an existing file to <path>.<timestamp>.bak before replacing '
						. 'it. Default true, and forced true for .php regardless of what is passed.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor, 'core.admin');

		$element = $this->vmtetAssertElement($this->requireString($arguments, 'element'));

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$relative  = ltrim(str_replace('\\', '/', $this->requireString($arguments, 'path')), '/');
		$content   = (string) ($arguments['content'] ?? '');
		$extension = strtolower(pathinfo($relative, \PATHINFO_EXTENSION));
		$isPhp     = $extension === 'php';

		if ($extension === '') {
			return ToolResult::error(
				'Refused: "' . $relative . '" has no file extension. Every file in these templates has one, '
				. 'and an extensionless write is far more likely to be a malformed path than an intended '
				. 'file.'
			);
		}

		// Hidden files (.htaccess, .user.ini and the like) are server or PHP
		// configuration, not template files, and a php.ini can change how PHP
		// runs in the folder. No VMT/ET template ships either.
		$baseName = strtolower(basename($relative));

		if (str_starts_with($baseName, '.') || $baseName === 'php.ini') {
			return ToolResult::error(
				'Refused: "' . basename($relative) . '" is a hidden or server configuration file, not a '
				. 'template file. This tool does not write those.'
			);
		}

		if ($extension === 'bak') {
			return ToolResult::error(
				'Refused: .bak is the extension this tool uses for its own backups. Writing one by hand '
				. 'would make a real backup indistinguishable from a deliberate file.'
			);
		}

		if ($isPhp && !($arguments['allow_php'] ?? false)) {
			return ToolResult::json([
				'ok'    => false,
				'error' => 'Refused: writing .php requires allow_php:true, and it was not set.',
				'path'  => 'templates/' . $element . '/' . $relative,
				'why'   => 'This file is executed on every page render that uses it. A syntax error or a '
					. 'call to a method that no longer exists white-screens the storefront immediately, '
					. 'with no staging step between this write and customers seeing it. Core '
					. 'cs-mcp-for-j refuses .php writes outright (TemplateFilePathTrait.php:151-158) for '
					. 'this reason; this add-on allows them only because patching VirtueMart overrides is '
					. 'the job, and only with the flag set on each individual call.',
				'to_proceed' => 'Call again with allow_php:true. An existing file will be backed up to '
					. '<path>.<timestamp>.bak automatically and the backup path returned.',
				'safer_first_step' => 'Run diff_vmtet_override on this path first if it is an override — '
					. 'you may find the change you are about to make is already upstream.',
			], true);
		}

		if (!$isPhp && !\in_array($extension, self::SAFE_EXTENSIONS, true)) {
			return ToolResult::error(
				'Refused: .' . $extension . ' is not a writable extension. Allowed without a flag: '
				. implode(', ', self::SAFE_EXTENSIONS) . '. .php is allowed with allow_php:true. Binary '
				. 'assets — images and fonts — cannot be written through this tool at all, because its '
				. 'content argument is text and a binary written through it would be corrupt.'
			);
		}

		if ($isPhp && ($syntaxError = $this->syntaxError($content)) !== null) {
			return ToolResult::json([
				'ok'    => false,
				'error' => 'Refused: the PHP content does not parse. ' . $syntaxError,
				'path'  => 'templates/' . $element . '/' . $relative,
				'why'   => 'Writing this would take down every page that renders through it. Nothing was '
					. 'written.',
			], true);
		}

		try {
			$absolute = $this->prepareTarget($element, $relative, (bool) ($arguments['create_dirs'] ?? false));
		} catch (\RuntimeException $e) {
			return ToolResult::error($e->getMessage());
		}

		if (is_dir($absolute)) {
			return ToolResult::error('templates/' . $element . '/' . $relative . ' is a folder.');
		}

		$existed      = is_file($absolute);
		$previousSize = $existed ? (int) filesize($absolute) : null;
		$previousHash = $existed ? (string) @hash_file('sha256', $absolute) : null;

		$wantBackup = $isPhp || (bool) ($arguments['backup'] ?? true);
		$backupPath = null;

		if ($existed && $wantBackup) {
			$backupPath = $this->backup($absolute);

			if ($backupPath === null) {
				return ToolResult::error(
					'Refused: could not create a backup of templates/' . $element . '/' . $relative
					. '. Refusing to overwrite a file that cannot be restored. Check filesystem permissions '
					. 'on the containing folder — the web server user needs write access to the DIRECTORY, '
					. 'not just to the file.'
				);
			}
		}

		// Preserve the mode of the file being replaced. rename() puts the temp
		// file's mode on the target, so without this every overwrite silently
		// tightens a 0664 group-writable file to tempnam's 0600 and the next
		// FTP or cPanel edit fails.
		$mode    = $existed ? (fileperms($absolute) & 0777) : self::NEW_FILE_MODE;
		$written = $this->writeAtomically($absolute, $content, $mode);

		if ($written === null) {
			return ToolResult::error(
				'Failed to write templates/' . $element . '/' . $relative . '. Check filesystem permissions '
				. 'on the template directory — the web server user needs write access to the DIRECTORY, '
				. 'not just to the file.'
				. ($backupPath === null ? '' : ' A backup was already made at ' . $backupPath . '.')
			);
		}

		return ToolResult::json([
			'ok'             => true,
			'element'        => $element,
			'path'           => $relative,
			'site_path'      => 'templates/' . $element . '/' . $relative,
			'created'        => !$existed,
			'overwritten'    => $existed,
			'is_php'         => $isPhp,
			'previous_size'  => $previousSize,
			'previous_sha256' => $previousHash,
			'bytes_written'  => $written,
			'sha256'         => hash('sha256', $content),
			'mode'           => sprintf('%04o', $mode),
			'backup_path'    => $backupPath === null
				? null
				: 'templates/' . $element . '/' . ltrim(str_replace(
					'\\',
					'/',
					substr($backupPath, \strlen((string) realpath($this->vmtetTemplatePath($element))))
				), '/'),
			'syntax_checked' => $isPhp ? $this->canSyntaxCheck() : null,
			'takes_effect'   => 'immediately',
			'warning'        => $this->warning($isPhp, $relative, $backupPath !== null),
			'revert'         => $backupPath === null
				? null
				: 'To revert, copy the .bak file back over ' . $relative . '.',
			'note'           => 'Reinstalling or updating this template through Joomla overwrites this '
				. 'file. It is a vendor file, not a custom one, so the change must be re-applied after '
				. 'every template release — that is what the fleet patch workflow is for.',
		]);
	}

	private function warning(bool $isPhp, string $relative, bool $backedUp): ?string
	{
		$parts = [];

		if ($isPhp) {
			$parts[] = 'This is executable PHP and it is live on the site right now. Load a page that '
				. 'renders through it before walking away — a fatal here is a white screen for every '
				. 'visitor, and nothing will tell you about it.';
		}

		if ($backedUp) {
			$parts[] = 'The .bak file sits inside the template folder, which is web-served. A .bak '
				. 'extension is not executed by PHP, so there is no code-execution risk, but the file IS '
				. 'readable over HTTP as plain text — meaning the previous source is exposed to anyone who '
				. 'guesses the URL. Delete it once the change is verified.';
		}

		if (str_starts_with($relative, 'html/com_virtuemart/')) {
			$parts[] = 'This is a VirtueMart override, so it now shadows the core view again at whatever '
				. 'state you just wrote. Run check_vmtet_override_drift afterwards to confirm the result '
				. 'is what you intended.';
		}

		return $parts === [] ? null : implode(' ', $parts);
	}

	/**
	 * Syntax-check PHP content before writing it.
	 *
	 * Uses the tokeniser rather than shelling out to `php -l`, because exec()
	 * is disabled on most shared hosting and a check that silently does not
	 * run is worse than no check. Returns null when the content parses or when
	 * checking is not possible; the response reports which happened.
	 */
	private function syntaxError(string $content): ?string
	{
		if (!$this->canSyntaxCheck()) {
			return null;
		}

		// A file that does not open with <?php is almost certainly not the
		// whole file the caller meant to write.
		if (!str_contains($content, '<?php')) {
			return 'The content contains no <?php opening tag. A template override that is not PHP would '
				. 'be output verbatim to the browser.';
		}

		try {
			// @phpstan-ignore-next-line — the tokeniser is the point. The @ silences
			// its warnings; a parse error still throws and is caught below.
			$result = @\token_get_all($content, \TOKEN_PARSE);
		} catch (\ParseError $e) {
			return 'Parse error: ' . $e->getMessage() . ' (line ' . $e->getLine() . ').';
		}

		return $result === [] ? 'The content produced no PHP tokens at all.' : null;
	}

	private function canSyntaxCheck(): bool
	{
		return \function_exists('token_get_all') && \defined('TOKEN_PARSE');
	}

	/**
	 * Copy the existing file to a timestamped sibling.
	 *
	 * copy() rather than rename() so the original stays in place until the
	 * atomic write replaces it; a failure here therefore never leaves the site
	 * with a missing override.
	 */
	private function backup(string $absolute): ?string
	{
		$target = $absolute . '.' . date('Ymd-His') . '.bak';

		// Vanishingly unlikely, but two writes in the same second must not
		// overwrite each other's backup.
		$suffix = 0;

		while (file_exists($target) && $suffix < 100) {
			$suffix++;
			$target = $absolute . '.' . date('Ymd-His') . '-' . $suffix . '.bak';
		}

		return @copy($absolute, $target) ? $target : null;
	}

	/**
	 * Resolve the write target, creating parents on request.
	 *
	 * Each ancestor is resolved through vmtetResolvePath in turn rather than
	 * by concatenation, so the traversal and symlink checks run at every level
	 * — including on directories this call is about to create.
	 */
	private function prepareTarget(string $element, string $relative, bool $createDirs): string
	{
		$segments = array_values(array_filter(
			explode('/', $relative),
			static fn (string $s): bool => $s !== ''
		));

		if ($segments === []) {
			throw new \RuntimeException('path is required.');
		}

		$walked = [];

		foreach (\array_slice($segments, 0, -1) as $segment) {
			$walked[] = $segment;
			$partial  = implode('/', $walked);
			$directory = $this->vmtetResolvePath($element, $partial, true);

			if (is_dir($directory)) {
				continue;
			}

			if (is_file($directory)) {
				throw new \RuntimeException(
					'templates/' . $element . '/' . $partial . ' is a file, so it cannot contain '
					. $relative . '.'
				);
			}

			if (!$createDirs) {
				throw new \RuntimeException(
					'Parent folder templates/' . $element . '/' . $partial . ' does not exist. Pass '
					. 'create_dirs:true to create it.'
				);
			}

			if (!@mkdir($directory, 0755) && !is_dir($directory)) {
				throw new \RuntimeException(
					'Could not create templates/' . $element . '/' . $partial . ' — check filesystem '
					. 'permissions.'
				);
			}
		}

		return $this->vmtetResolvePath($element, $relative, true);
	}

	/**
	 * Write via a temp file in the same directory, then rename.
	 *
	 * Same directory matters twice: rename() is only atomic within a
	 * filesystem, and a temp file elsewhere would land with the wrong
	 * ownership. A partial write therefore never leaves a truncated override
	 * serving the storefront.
	 *
	 * @return int|null bytes written, or null on failure
	 */
	private function writeAtomically(string $absolute, string $content, int $mode): ?int
	{
		$directory = \dirname($absolute);
		$temp      = @tempnam($directory, '.vmtet-write-');

		// tempnam falls back to the system temp dir when $directory is not
		// writable, which would break the atomicity guarantee — treat that as
		// a failure. Separators are normalised first: on Windows JPATH_SITE is
		// backslashed while callers join with "/", so a raw compare would
		// reject a perfectly good temp file.
		$normalise = static fn (string $path): string => rtrim(str_replace('\\', '/', $path), '/');

		if ($temp === false || $normalise(\dirname($temp)) !== $normalise($directory)) {
			if (\is_string($temp)) {
				@unlink($temp);
			}

			return null;
		}

		$bytes = @file_put_contents($temp, $content);

		if ($bytes === false) {
			@unlink($temp);

			return null;
		}

		@chmod($temp, $mode);

		if (!@rename($temp, $absolute)) {
			@unlink($temp);

			return null;
		}

		return (int) $bytes;
	}
}
