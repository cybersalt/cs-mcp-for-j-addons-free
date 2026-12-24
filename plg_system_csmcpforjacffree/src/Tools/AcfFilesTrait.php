<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use NRFramework\File;
use NRFramework\SmartTags;

/**
 * Files that belong to an item.
 *
 * An upload field and a gallery own the files named in them: they go when the item is
 * deleted for good. So an upload field gets its own copy of a file, in its own upload
 * folder, and a file of an item is only for accounts that may see that item.
 */
trait AcfFilesTrait
{
	/** folder => [path in lower case => [[field id, item id], …]], for this call */
	protected array $acfNamed = [];

	/** The item, and the field its value is stored under, that this call writes to. */
	protected ?array $acfItem = null;

	/** Paths named in the value that stays: other rows and other fields of a subform. */
	protected array $acfElsewhere = [];

	/** Paths the value had before in the place that is written now. */
	protected array $acfBefore = [];

	/** Those of them that this call leaves in their place. */
	protected array $acfKept = [];

	/** [from, to] of the copies to make once everything is checked and confirmed. */
	protected array $acfCopies = [];

	/** Paths given out in this call. */
	protected array $acfGiven = [];

	/** Things to tell about what was stored. */
	protected array $acfNotes = [];

	protected function acfWritesTo(array $field, array $item): void
	{
		$this->acfItem  = $item + ['field_id' => $field['id']];
		$this->acfNamed = $this->acfElsewhere = $this->acfBefore = $this->acfKept = $this->acfCopies = $this->acfGiven = $this->acfNotes = [];
	}

	// ------------------------------------------------------- who names which file

	/** Every text in a stored value, one per line, with plain slashes. */
	protected function acfTextsOf(mixed $value): string
	{
		if (is_string($value) && $value !== '' && in_array($value[0], ['{', '['], true) && is_array($in = json_decode($value, true))) {
			$value = $in;
		}
		if (is_array($value)) {
			return implode("\n", array_map(fn ($v) => $this->acfTextsOf($v), $value));
		}

		return is_scalar($value) ? str_replace('\\', '/', (string) $value) : '';
	}

	/** Paths of files below a folder that a text names, also in the spelling of addresses; a path ends at a quote, a bracket or the end of the line. @return string[] */
	protected function acfPathsIn(string $text, string $folder): array
	{
		$out = [];
		foreach (array_unique([$text, rawurldecode(html_entity_decode($text, ENT_QUOTES | ENT_HTML5))]) as $one) {
			preg_match_all('#(?=(' . preg_quote(mb_strtolower($folder), '#') . '/[^"\'<>|?\#\r\n]{1,255}))#', mb_strtolower((string) preg_replace('#/{2,}#', '/', $one)), $m);
			$out = [...$out, ...$m[1]];
		}

		return array_values(array_unique($out));
	}

	/** The folder as a pattern for LIKE, with room for the ways a path can be written. */
	protected function acfFolderLike(string $folder): string
	{
		$db = $this->db;

		return $db->quote('%' . implode('%', array_map(static fn ($part) => $db->escape($part, true), preg_split('#[^A-Za-z0-9._-]+#', $folder) ?: [])) . '%', false);
	}

	/** Which values name files below a folder. One search per folder and call, however many files are asked about. */
	protected function acfNamedIn(string $folder): array
	{
		if (!isset($this->acfNamed[$folder])) {
			$db   = $this->db;
			$out  = [];
			$db->setQuery($db->getQuery(true)->select($db->quoteName(['field_id', 'item_id', 'value']))->from($db->quoteName('#__fields_values'))
				->where($db->quoteName('value') . ' LIKE ' . $this->acfFolderLike($folder)));
			foreach ($db->getIterator() as $row) {
				foreach ($this->acfPathsIn($this->acfTextsOf((string) $row->value), $folder) as $path) {
					$out[$path][$row->field_id . '-' . $row->item_id] = [(int) $row->field_id, (int) $row->item_id];
				}
			}
			$this->acfNamed[$folder] = $out;
		}

		return $this->acfNamed[$folder];
	}

	/** @return array[] [field id, item id] of the values that name this file */
	protected function acfFileNamedBy(string $file): array
	{
		$file = mb_strtolower($file);
		$out  = [];
		foreach ($this->acfNamedIn(dirname($file)) as $path => $by) {
			if (str_starts_with((string) $path, $file)) {
				$out += $by;
			}
		}

		return $out;
	}

	/** The path the file really has, after links and with the capitals of the disk. */
	protected function acfRealPath(string $file): string
	{
		$root = realpath(JPATH_ROOT);
		$real = realpath(JPATH_ROOT . '/' . $file);

		return $root !== false && $real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) ? str_replace('\\', '/', substr($real, strlen($root) + 1)) : $file;
	}

	/**
	 * May this account see the file? Who may open the Media Manager sees images and
	 * files there. Everything else goes by the items that name the file: all of them
	 * must be readable. A file in the folders of galleries and uploads that nothing
	 * names is for Super Users.
	 */
	protected function acfMayUseFile(string $file): bool
	{
		if ($this->acfActor === null || $this->acfActorIsSuper()) {
			return true;
		}
		foreach (array_unique([$file, $this->acfRealPath($file)]) as $path) {
			if (!str_starts_with(strtolower($path), 'media/') && $this->acfActor->authorise('core.manage', 'com_media')) {
				continue;
			}
			$by = $this->acfFileNamedBy($path);
			if ($by === [] ? $this->acfIsOwnedFolder($path) : array_filter($by, fn ($one) => !$this->acfMayReadValueOf(...$one)) !== []) {
				return false;
			}
		}

		return true;
	}

	/** A folder of galleries or uploads: every file in it must be one this account may see. */
	protected function acfMaySeeFolder(string $folder): bool
	{
		if ($this->acfActorIsSuper() || (!$this->acfIsOwnedFolder($folder) && !$this->acfIsOwnedFolder($this->acfRealPath($folder)))) {
			return true;
		}
		$files = array_filter(scandir(JPATH_ROOT . '/' . $folder) ?: [], static fn ($f) => $f[0] !== '.' && $f !== 'index.html' && is_file(JPATH_ROOT . '/' . $folder . '/' . $f));

		return $files !== [] && array_filter($files, fn ($f) => !$this->acfMayUseFile("$folder/$f")) === [];
	}

	/** The folders Advanced Custom Fields keeps the files of items in. */
	protected function acfIsOwnedFolder(string $path): bool
	{
		return preg_match('#^media/acf(gallery|upload)(/|$)#iD', $path) === 1;
	}

	protected function acfMayReadValueOf(int $fieldId, int $itemId): bool
	{
		static $known = [];
		$key = $this->acfActor->id . '-' . $fieldId . '-' . $itemId;
		if (!isset($known[$key])) {
			$field       = $this->acfFieldRow($fieldId);
			$item        = $field === null || !$this->acfFieldLevel($this->acfActor, $field) ? null : $this->acfItemRow((string) $field['context'], $itemId);
			$known[$key] = $item !== null && $this->acfMayReadItem($this->acfActor, (string) $field['context'], $item);
		}

		return $known[$key];
	}

	// ------------------------------------------------------- copies for an upload field

	/** Where the file of an upload field goes: [folder, name], from the field's own options. */
	protected function acfUploadTarget(array $field, string $file, int $index, int $total, string $label): array
	{
		$p    = $field['fieldparams'];
		$path = trim(str_replace('\\', '/', (string) ($p['upload_folder'] ?? '')), '/ ') ?: 'media/acfupload';
		$bad  = fn (string $why): never => $this->acfBad("$label: the upload folder of this field (" . $this->acfShow($p['upload_folder'] ?? '') . ") $why. Change its option upload_folder.");
		if (strpbrk($this->acfWithoutTags($path, 'folder'), '{}') !== false) {
			$bad('holds tags that this tool does not work out');
		}
		$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		$safe      = (string) $this->acfQuiet(static fn () => File::makeSafe(pathinfo($file, PATHINFO_FILENAME) . '.' . $extension));
		$name      = trim((string) preg_replace('/[^\w-]+/u', '_', pathinfo($safe, PATHINFO_FILENAME)), '_') ?: 'file';
		if ((string) ($p['randomize_filename'] ?? '0') === '1') {
			$name = bin2hex(random_bytes(6)) . '_' . $name;
		}
		$item = $this->acfItem;
		$path = strtr($path, [
			'{acf.item.id}'        => (string) $item['id'],
			'{acf.item.author_id}' => $item['kind'] === 'user' ? '' : (string) $item['creator'],
			'{acf.item.alias}'     => $this->acfAliasOf(['article' => '#__content', 'contact' => '#__contact_details', 'category' => '#__categories'][$item['kind']] ?? '', $item['id']),
			'{acf.item.cat_id}'    => $item['kind'] === 'category' ? '' : (string) $item['catid'],
			'{acf.item.cat_alias}' => $item['kind'] === 'category' ? '' : $this->acfAliasOf('#__categories', (int) $item['catid']),
			'{acf.field.id}'       => (string) $field['id'],
			'{acf.file.filename}'  => $name,
			'{acf.file.basename}'  => "$name.$extension",
			'{acf.file.extension}' => $extension,
			'{acf.file.index}'     => (string) $index,
			'{acf.file.total}'     => (string) $total,
		]);
		if (str_contains($path, '{')) {
			$path = (string) $this->acfQuiet(static fn () => (new SmartTags())->replace($path));
		}
		$path = trim((string) preg_replace('#/+#', '/', str_replace('\\', '/', $path)), '/');
		if (str_contains(basename($path), '.')) {
			// With an ending the last part is the name of the file.
			if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== $extension) {
				$bad('ends in something with a dot, which would become the name of the file');
			}
			$name = pathinfo($path, PATHINFO_FILENAME);
			$path = dirname($path);
		}
		$there = $path;
		while (str_contains($there, '/') && !file_exists(JPATH_ROOT . '/' . $there)) {
			$there = dirname($there);
		}
		if (!$this->acfInMediaFolder("$path/$name.$extension") || !$this->acfReallyInside($there) || preg_match('#^media/acfgallery(/|$)#iD', $path)) {
			$bad('does not lead to a folder for uploads inside images, files or media');
		}

		return [$path, $name, $extension];
	}

	private function acfAliasOf(string $table, int $id): string
	{
		$db = $this->db;

		return $table === '' || $id === 0 ? ''
			: (string) $db->setQuery($db->getQuery(true)->select($db->quoteName('alias'))->from($db->quoteName($table))->where($db->quoteName('id') . ' = ' . $id))->loadResult();
	}

	/**
	 * The file an upload field gets for the one that was named: always a copy in its
	 * upload folder, because the file goes with the item. Only a file that this field
	 * already holds on this item stays as it is.
	 */
	protected function acfOwnCopy(array $field, string $file, int $index, int $total, string $label): string
	{
		$real = mb_strtolower($this->acfRealPath($file));
		foreach (array_diff_key($this->acfBefore, $this->acfKept) as $i => $old) {
			if (mb_strtolower($this->acfRealPath($old)) === $real) {
				$this->acfKept[$i] = true;

				return $this->acfGiven[] = $old;
			}
		}
		$max = (float) ($field['fieldparams']['max_file_size'] ?? 0);
		if ($max > 0 && filesize(JPATH_ROOT . '/' . $file) > $max * 1048576) {
			$this->acfBad("$label: " . $this->acfShow($file) . " is larger than the $max MB this field takes (its option max_file_size).");
		}
		[$folder, $name, $extension] = $this->acfUploadTarget($field, $file, $index, $total, $label);
		// The same call twice, or a new title for the same file: the copy made before does.
		$hash = null;
		foreach ($this->acfBefore as $old) {
			$path = JPATH_ROOT . '/' . $old;
			if ($this->acfInMediaFolder($old) && is_file($path) && strtolower(pathinfo($old, PATHINFO_EXTENSION)) === $extension && filesize($path) === filesize(JPATH_ROOT . '/' . $file)
				&& mb_strtolower(dirname($this->acfRealPath($old))) === mb_strtolower($folder) && hash_file('sha256', $path) === ($hash ??= hash_file('sha256', JPATH_ROOT . '/' . $file)) && $this->acfIsOnlyHere($old)) {
				return $this->acfGiven[] = $old;
			}
		}
		$to = "$folder/$name.$extension";
		for ($n = 1; file_exists(JPATH_ROOT . '/' . $to) || in_array(mb_strtolower($to), array_map('mb_strtolower', $this->acfGiven), true) || $this->acfFileNamedBy($to) !== []; $n++) {
			$to = "$folder/{$name}_copy_$n.$extension";
		}
		$this->acfCopies[] = [$file, $to];

		return $this->acfGiven[] = $to;
	}

	/** Is the file in no other value, no other row and not given out in this call? */
	protected function acfIsOnlyHere(string $file): bool
	{
		$low = mb_strtolower($file);
		foreach ([...$this->acfElsewhere, ...$this->acfGiven] as $other) {
			if (str_starts_with(mb_strtolower($other), $low)) {
				return false;
			}
		}

		return array_diff_key($this->acfFileNamedBy($file), [$this->acfItem['field_id'] . '-' . $this->acfItem['id'] => 1]) === [];
	}

	/** Makes the copies that were planned. @return string[] what was made */
	protected function acfMakeCopies(): array
	{
		$made = [];
		try {
			foreach ($this->acfCopies as [$from, $to]) {
				$got = (string) $this->acfQuiet(static fn () => File::copy(JPATH_ROOT . '/' . $from, JPATH_ROOT . '/' . $to));
				$got = ltrim(str_replace('\\', '/', substr($got, strlen(JPATH_ROOT))), '/');
				$made[] = $got;
				if ($got !== $to || !is_file(JPATH_ROOT . '/' . $to)) {
					throw new \RuntimeException('The copy did not get the name it should have.');
				}
			}
		} catch (\Throwable $e) {
			$this->acfDropCopies($made);
			throw new McpException(-32603, 'The files could not be copied into the upload folder of the field, so nothing was saved. ' . $this->acfShow(mb_substr(trim(str_replace([JPATH_ROOT, str_replace('\\', '/', JPATH_ROOT)], '', strip_tags($e->getMessage()))), 0, 200)));
		}

		return $made;
	}

	/** @param string[] $files copies this call has just made */
	protected function acfDropCopies(array $files): void
	{
		foreach ($files as $file) {
			if ($this->acfInMediaFolder($file) && is_file(JPATH_ROOT . '/' . $file)) {
				@unlink(JPATH_ROOT . '/' . $file);
			}
		}
	}

	/** What to know about the files of an upload field after storing it. @param string[] $now paths in the place that was written */
	protected function acfUploadNotes(array $field, array $now): void
	{
		foreach ($this->acfCopies as [$from, $to]) {
			$this->acfNotes[] = "$from was copied to $to. The original stays where it is.";
		}
		if ($now !== []) {
			$this->acfNotes[] = 'The files in an upload field belong to the item: when it is deleted for good, they are deleted too.' . ($this->acfCopies !== [] ? ' That goes for the copy, not for the original.' : '');
		}
		if ($this->acfCopies !== [] && (string) ($field['fieldparams']['resize_images'] ?? '0') === '1') {
			$this->acfNotes[] = 'The field makes pictures smaller when a visitor uploads them (resize_images); these copies keep their size.';
		}
		$left = array_values(array_filter(array_diff($this->acfBefore, $now), fn ($f) => $this->acfInMediaFolder($f) && is_file(JPATH_ROOT . '/' . $f)));
		if ($left !== []) {
			$this->acfNotes[] = 'No longer in the field, but still on the site: ' . implode(', ', array_slice($left, 0, 10)) . (count($left) > 10 ? ' and ' . (count($left) - 10) . ' more' : '') . '.';
		}
	}

	/** @return string[] the files a stored value of an upload field names */
	protected function acfUploadFiles(array $field, mixed $native): array
	{
		$out = $native === '' || $native === [] || $native === null ? [] : (array) $this->acfValueOut($field, $native);

		return array_values(array_filter(array_map(static fn ($x) => ltrim(str_replace('\\', '/', (string) ($x['file'] ?? '')), '/'), $out)));
	}
}
