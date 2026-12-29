<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\Database\DatabaseQuery;

/**
 * Where Easy Custom Code keeps things, and its own library.
 *
 * Reading and switching off use plain queries, so that they also work when the
 * extension's own files are damaged. Saving goes through its library, which compiles
 * the code and writes the CSS and JavaScript files.
 */
trait EasycustomcodeStoreTrait
{
	private string $ecTested = '1.0.0';
	private array|false|null $ecComponentRow = false;

	/** The assets as they were stored when the tool read them. */
	private array $ecSaved = [];

	/** What the call does now, how to take back what it added, and may something be saved already? For ecWatch(). */
	private ?string $ecDoing = null;
	private ?\Closure $ecUndo = null;
	private bool $ecSaving = false;
	private bool $ecWatched = false;

	/** Seconds the last compile took. */
	private float $ecTook = 0.0;

	private ?string $ecShowErrors = null;

	protected function ecComponent(): ?array
	{
		if ($this->ecComponentRow === false) {
			$this->ecComponentRow = $this->ecExtension('component', 'com_easycustomcode');
		}

		return $this->ecComponentRow;
	}

	protected function ecExtension(string $type, string $element, string $folder = ''): ?array
	{
		$db    = $this->db;
		$query = $this->ecQuery()
			->select($db->quoteName(['extension_id', 'enabled', 'params', 'manifest_cache']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote($type))
			->where($db->quoteName('element') . ' = ' . $db->quote($element));
		if ($folder !== '') {
			$query->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
		}

		return $db->setQuery($query)->loadAssoc() ?: null;
	}

	/** Does the site print codes at all? */
	protected function ecPrints(): bool
	{
		return $this->ecSilent() === null;
	}

	/** Why the site prints no code at all; null when it does. */
	protected function ecSilent(): ?string
	{
		if (!$this->ecPluginOn('system', 'easycustomcode')) {
			return 'The plugin "System - Easy Custom Code" is off or missing';
		}

		return $this->ecLibrary() ? null : 'Program files of Easy Custom Code are missing';
	}

	protected function ecPluginOn(string $folder, string $element): bool
	{
		return (int) ($this->ecExtension('plugin', $element, $folder)['enabled'] ?? 0) === 1;
	}

	/** free, pro or unknown: the manifest and the library have to say the same. */
	protected function ecEdition(): string
	{
		$file = JPATH_ADMINISTRATOR . '/components/com_easycustomcode/easycustomcode.xml';
		$xml  = is_file($file) ? (string) file_get_contents($file) : '';
		if (preg_match('#<variant>\s*(free|pro)\s*</variant>#i', $xml, $m) !== 1) {
			return 'unknown';
		}
		$says = strtolower($m[1]);

		return $this->ecLibrary() && \Web357\EasyCustomCode\Edition::isPro() !== ($says === 'pro') ? 'unknown' : $says;
	}

	/** Does the site print the way the Pro edition does (all codes, page rules)? */
	protected function ecRunsAsPro(): bool
	{
		return $this->ecLibrary() ? \Web357\EasyCustomCode\Edition::isPro() : $this->ecEdition() === 'pro';
	}

	protected function ecVersion(): string
	{
		return (string) ((json_decode((string) ($this->ecComponent()['manifest_cache'] ?? ''), true) ?: [])['version'] ?? 'unknown');
	}

	protected function ecLibrary(): bool
	{
		$file = JPATH_ADMINISTRATOR . '/components/com_easycustomcode/lib/autoload.php';
		if (!is_file($file)) {
			return false;
		}
		require_once $file;

		return class_exists(\Web357\EasyCustomCode\Edition::class);
	}

	private function ecService(): \Web357\EasyCustomCode\AssetService
	{
		if (!$this->ecLibrary()) {
			throw new McpException(-32001, 'The program files of Easy Custom Code are incomplete on this site. Install it again.' . ($this->ecSaving ? '' : ' Nothing was changed.'));
		}

		return new \Web357\EasyCustomCode\AssetService(
			\Web357\EasyCustomCode\Services::repository(),
			\Web357\EasyCustomCode\Services::files(),
			\Web357\EasyCustomCode\Services::settings()
		);
	}

	/** Is the table there, with the columns these tools know? */
	protected function ecRequireTable(): void
	{
		if (!in_array($this->db->getPrefix() . 'easycustomcode_assets', $this->db->getTableList(), true)) {
			throw new McpException(-32001, 'The database table #__easycustomcode_assets of Easy Custom Code is missing. Install the extension again to create it.');
		}
		$gone = array_diff(['id', 'title', 'type', 'position', 'code', 'compiled', 'rules', 'published', 'ordering', 'created', 'modified'], array_keys($this->db->getTableColumns('#__easycustomcode_assets')));
		if ($gone !== []) {
			throw new McpException(-32001, 'This version of Easy Custom Code is not supported yet. These tools were tested with ' . $this->ecTested . ', this site has ' . $this->ecVersion()
				. ', and its table has no column ' . implode(', ', $gone) . '. Nothing was changed. Look for a newer version of this add-on.');
		}
	}

	protected function ecQuery(): DatabaseQuery
	{
		return method_exists($this->db, 'createQuery') ? $this->db->createQuery() : $this->db->getQuery(true);
	}

	/** @return array<int, array> every asset by id, in the order of the screen and the page */
	protected function ecRows(): array
	{
		$db   = $this->db;
		$rows = [];
		$list = (array) $db->setQuery($this->ecQuery()->select('*')->from($db->quoteName('#__easycustomcode_assets'))
			->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC'))->loadAssocList();
		foreach ($list as $row) {
			foreach (['id', 'published', 'ordering'] as $key) {
				$row[$key] = (int) $row[$key];
			}
			$rows[$row['id']] = $row;
		}
		$this->ecSaved = $rows;

		return $rows;
	}

	protected function ecRow(array $rows, int $id): array
	{
		return $rows[$id] ?? throw $this->ecBad('There is no asset with id ' . $id . '. list_easycustomcode_assets shows them.');
	}

	/** What a save would store for this asset: checked and compiled by the library, nothing written. */
	protected function ecPrepare(array $row): array
	{
		if ($row['type'] === 'css') {
			$this->ecCheckLess($row);
		}
		$began = microtime(true);
		$this->ecWatch('compiling ' . $this->ecName($row));
		try {
			$done = $this->ecService()->prepare([
				'title' => $row['title'], 'type' => $row['type'], 'position' => $row['position'], 'code' => $row['code'],
				'rules' => $row['rules'] ?? '', 'published' => $row['published'],
			]);
		} catch (\Web357\EasyCustomCode\ValidationException $e) {
			// The first line only: below it the compiler quotes the code.
			$why = str_replace(' in anonymous-file-0.less', '', trim(explode("\n", $e->getMessage())[0]));
			throw $this->ecBad(ucfirst($this->ecName($row)) . ': ' . rtrim($why, '. ') . '.');
		} finally {
			$this->ecTook = microtime(true) - $began;
			$this->ecWatch(self::READING);
		}
		$row = array_replace($row, array_diff_key($done, ['notices' => 1]));
		if (!$this->ecRunsAsPro()) {
			// The free edition leaves stored page rules alone.
			$row['rules'] = $this->ecSaved[$row['id']]['rules'] ?? '';
		}
		if ($done['notices'] !== []) {
			$row['notices'] = $done['notices'];
		}
		// Saving writes the file again, so visitors get the compiled text whatever the file holds now.
		$row['fresh'] = true;

		return $row;
	}

	/** Refuses a code that would run out of time while it is saved: saving compiles it once more. */
	protected function ecRequireTime(array $row): void
	{
		if ($this->ecTimeLeft() < $this->ecTook * 1.5) {
			throw $this->ecBad('Compiling ' . $this->ecName($row) . ' took ' . round($this->ecTook, 1) . ' seconds, and saving compiles it once more. That is more than this server safely gives one call. Make the code smaller, or spread it over several assets.');
		}
	}

	/**
	 * PHP cannot catch running out of memory or time. The answer then comes from the end of the
	 * request, after the undo: a refusal of the tool instead of an error page.
	 *
	 * run() watches the whole call; the steps in it say what they do. With $saving the answer does not
	 * claim that nothing was changed. $undo returns what to say when it could not put everything back.
	 */
	protected function ecWatch(string $doing, ?\Closure $undo = null, bool $saving = false): void
	{
		$this->ecDoing  = $doing;
		$this->ecUndo   = $undo;
		$this->ecSaving = $saving;
		// A stop would otherwise print a path of the server before the answer.
		$this->ecShowErrors ??= (string) ini_get('display_errors');
		@ini_set('display_errors', '0');
		if ($this->ecWatched) {
			return;
		}
		$this->ecWatched = true;
		$answer = function (): void {
			if (($text = $this->ecStopped()) === null) {
				return;
			}
			while (ob_get_level() > 0 && @ob_end_clean()) {
				continue;
			}
			echo $text;
			exit;
		};
		// Joomla writes its error page before our turn at the end of the request comes. It first has to
		// load a class for that, and that is the moment to answer.
		spl_autoload_register($answer, true, true);
		register_shutdown_function($answer);
	}

	/** After a stop by PHP: the undo, and the refusal to send instead of the error page. Null when there was no stop. */
	private function ecStopped(): ?string
	{
		$error = error_get_last();
		if ($this->ecDoing === null || ($error['type'] ?? 0) !== E_ERROR) {
			return null;
		}
		if ((int) ini_get('memory_limit') > 0) {
			@ini_set('memory_limit', (string) (memory_get_usage(true) + 67108864));
		}
		$doing         = $this->ecDoing;
		$this->ecDoing = null;
		$why           = match (true) {
			str_starts_with((string) $error['message'], 'Maximum execution time')                          => 'it took more time than PHP allows on this site',
			preg_match('~^(?:Allowed memory size|Out of memory)~', (string) $error['message']) === 1 => 'it took more memory than PHP allows on this site',
			default                                                                                        => 'PHP ended with an error, which is in the error log of the server',
		};
		$text = $this->ecSaving ? '' : $this->ecNothing();
		if ($this->ecUndo !== null) {
			try {
				$text = ($this->ecUndo)() ?? $text;
			} catch (\Throwable $e) {
				$text = 'What this call had added could not be taken away completely; list_easycustomcode_assets shows what is there.';
			}
		}
		$text = trim($text . ' The server stopped this call while it was ' . $doing . ': ' . $why . '. ' . match (true) {
			$this->ecSaving                      => static::AFTER_STOP,
			$this->ecUndo !== null               => 'Send fewer assets in one call.',
			str_starts_with($doing, 'compiling') => 'With LESS that happens when a mixin calls itself without end. Correct the code, or leave it out.',
			default                              => 'Try it again, with less in one call where that is possible.',
		});
		$sent   = json_decode((string) file_get_contents('php://input'), true);
		$sent   = is_array($sent) ? $sent : [];
		$list   = array_is_list($sent) && $sent !== [];
		if ($list && count($sent) > 1) {
			$text = 'A call in this batch was stopped, so none of them has an answer; the ones before it may be done. For the stopped one: ' . $text;
		}
		$answer = static fn ($one) => ['jsonrpc' => '2.0', 'id' => is_array($one) ? ($one['id'] ?? null) : null, 'result' => ['content' => [['type' => 'text', 'text' => $text]], 'isError' => true]];
		if (!headers_sent()) {
			http_response_code(200);
			header('Content-Type: application/json; charset=utf-8');
			header('Cache-Control: no-store');
		}

		return (string) json_encode($list ? array_map($answer, $sent) : $answer($sent), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	protected function ecWatchEnd(): void
	{
		$this->ecDoing  = null;
		$this->ecUndo   = null;
		$this->ecSaving = false;
		if ($this->ecShowErrors !== null) {
			@ini_set('display_errors', $this->ecShowErrors);
			$this->ecShowErrors = null;
		}
	}

	/** Seconds this call may still use: well inside the time PHP and web servers usually give, with room to undo. */
	protected function ecTimeLeft(): float
	{
		$limit = (int) ini_get('max_execution_time');

		return ($limit > 0 ? min(25.0, $limit * 0.6) : 25.0) - (microtime(true) - (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)));
	}

	/**
	 * The id that the database gave to the last new row of this connection; 0 when there is none since
	 * the last call with $reset, or when it cannot be told.
	 */
	protected function ecNewId(bool $reset = false): int
	{
		try {
			return (int) $this->db->setQuery('SELECT LAST_INSERT_ID(' . ($reset ? '0' : '') . ')')->loadResult();
		} catch (\RuntimeException $e) {
			return 0;
		}
	}

	/** Save one asset the way the screen does; returns its id. */
	protected function ecStore(array $row): int
	{
		$saved = $this->ecService()->save(['id' => max(0, $row['id'])] + array_intersect_key($row, array_flip(['title', 'type', 'position', 'code', 'rules', 'published'])));

		return (int) $saved['id'];
	}

	/** Delete one asset with its files. */
	protected function ecRemove(int $id): void
	{
		$this->ecService()->delete($id);
	}

	/**
	 * How visitors get the text of a CSS or JavaScript asset: "file", "changed" (a file that holds
	 * other text than the one that was stored), "inline" (no file: printed in the page), or null for
	 * types without a file. Only "file" is good.
	 */
	protected function ecFile(array $row): ?string
	{
		if (!in_array($row['type'], ['css', 'js'], true) || $row['compiled'] === '') {
			return null;
		}
		$path = $this->ecFilePath($row);
		if ($path === null) {
			return 'inline';
		}

		return @filesize($path) === strlen($row['compiled']) && @md5_file($path) === md5($row['compiled']) ? 'file' : 'changed';
	}

	private function ecFilePath(array $row): ?string
	{
		if (!$this->ecLibrary()) {
			return null;
		}
		$files = \Web357\EasyCustomCode\Services::files();
		$path  = $files->path($row);
		clearstatcache(true, $path);

		return $files->exists($row) ? $path : null;
	}

	/** The text that visitors get now: a changed file goes out as it is. */
	protected function ecServed(array $row): string
	{
		return !isset($row['fresh']) && $this->ecFile($row) === 'changed' ? trim((string) @file_get_contents((string) $this->ecFilePath($row))) : $this->ecPayload($row);
	}

	/**
	 * Is this asset stored and written the way a save would do it now? $new is the result of ecPrepare().
	 * The rebuild tool and the health check both ask here.
	 *
	 * @return string|null what is wrong; null when nothing is
	 */
	protected function ecOutdated(array $row, array $new): ?string
	{
		if ($new['compiled'] !== $row['compiled']) {
			return 'saving it again would give visitors other text than now, for instance because minify was switched since';
		}

		return $this->ecFileWrong($row);
	}

	protected function ecFileWrong(array $row): ?string
	{
		return ['inline' => 'its file is missing, so its text goes into every page', 'changed' => 'its file does not hold the text that Easy Custom Code wrote, and visitors get what is in the file'][$this->ecFile($row) ?? ''] ?? null;
	}

	/** Removes preview files that ran out, and those that these tools made for one of these assets. */
	protected function ecTidyPreviews(array $ids = []): void
	{
		if (!is_dir(JPATH_ROOT . '/cache/com_easycustomcode/drafts') || !$this->ecLibrary()) {
			return;
		}
		\Web357\EasyCustomCode\Services::drafts()->purge();
		if ($ids === []) {
			return;
		}
		foreach ((array) glob(JPATH_ROOT . '/cache/com_easycustomcode/drafts/*.json') as $file) {
			foreach ((array) (json_decode((string) @file_get_contents($file), true)['assets'] ?? []) as $row) {
				if (!empty($row['tried']) && in_array((int) ($row['id'] ?? 0), $ids, true)) {
					@unlink($file);
					break;
				}
			}
		}
	}

	/** Remarks that go with every change of what runs on the site. */
	protected function ecAfterwards(bool $changed): array
	{
		$out = [];
		if (($why = $this->ecSilent()) !== null) {
			$out[] = $why . ', so no code runs on the site now.';
		} elseif ($changed && $this->ecPluginOn('system', 'cache')) {
			$out[] = 'Joomla\'s page cache is on: visitors can still get stored pages with the old code, and with links to CSS and JavaScript files that are gone. Empty it now with clear_cache (group "page").';
		}
		if ($changed) {
			$out[] = 'A CDN or another page cache in front of the site can show the old pages for some time; this is not checked.';
		}

		return $out;
	}
}
