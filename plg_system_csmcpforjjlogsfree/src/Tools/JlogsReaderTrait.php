<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

/**
 * Reads a log file from its end, in blocks, so its size doesn't matter.
 *
 * An entry is a line that starts with a date, with the lines below it that don't, such
 * as a stack trace. In a file without dates every line is an entry.
 */
trait JlogsReaderTrait
{
	/** The level words JLogs puts in colour, apart from ALL, which is no level of its own. */
	protected const LEVELS = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING', 'NOTICE', 'INFO', 'DEBUG'];

	private const BLOCK = 131072;

	/** Of a longer line or entry only the start is looked at, and the answer says so. */
	private const LONGEST = 65536;

	/**
	 * After this many lines without a date they count as entries of their own. The ones next
	 * to those that are shown are still used to see what has to be hidden.
	 */
	private const DATELESS   = 300;
	private const NEAR       = 100;
	private const NEAR_BYTES = 16384;

	/** All entries of one answer together. */
	private const ANSWER = 120000;

	/** Entries before "since" in a row, after which reading stops, and the answer says so. */
	protected const OLD_ENOUGH = 20000;

	/** What PHP calls its errors, as levels. */
	private const PHP_WORDS = ['fatal error' => 'ERROR', 'parse error' => 'ERROR', 'recoverable fatal error' => 'ERROR', 'catchable fatal error' => 'ERROR', 'core error' => 'ERROR', 'compile error' => 'ERROR',
		'core warning' => 'WARNING', 'compile warning' => 'WARNING', 'warning' => 'WARNING', 'notice' => 'NOTICE', 'deprecated' => 'NOTICE', 'strict standards' => 'NOTICE'];

	/** Where reading stopped because time was up; null when it did not. */
	private ?int $jlStoppedAt = null;

	/** The filters of the reading tools, for their schema. */
	protected function jlFilterSchema(): array
	{
		return [
			'levels'             => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::LEVELS], 'description' => 'Only entries with one of these levels: the first of these words, in capitals, in the first line of the entry. The words of PHP count too: Fatal error, Parse error, Recoverable fatal error, Core error, Compile error and Uncaught are ERROR, Warning is WARNING, Notice, Deprecated and Strict Standards are NOTICE. How many entries have no level at all is in the answer.'],
			'search'             => ['type' => 'string', 'description' => 'Only entries with this text, capitals or not. It looks at the text as these tools show it, so not at what is hidden.'],
			'since'              => ['type' => 'string', 'description' => 'Only entries from this moment on: 2026-12-31 or 2026-12-31 14:30. UTC, unless you add an offset such as +02:00.'],
			'until'              => ['type' => 'string', 'description' => 'Only entries up to this moment. A date alone includes that whole day.'],
			'show_personal_data' => ['type' => 'boolean', 'description' => 'true shows IP addresses, email addresses and labelled user names and phone numbers. Left out, they are hidden. Passwords, keys and tokens stay hidden either way.'],
		];
	}

	protected function jlFilters(array $arguments): array
	{
		$levels = $arguments['levels'] ?? [];
		if (!is_array($levels) || !array_is_list($levels) || (array_key_exists('levels', $arguments) && $levels === [])) {
			throw $this->jlBad('levels must be a list with one or more of: ' . implode(', ', self::LEVELS) . '.');
		}
		foreach ($levels as $level) {
			$this->jlChoice(['levels' => $level], 'levels', self::LEVELS);
		}
		$search = $this->jlText($arguments, 'search', 200);
		if ($search !== null && trim($search) === '') {
			throw $this->jlBad('search can\'t be empty.');
		}
		$personal = $this->jlBool($arguments, 'show_personal_data') === true;
		if ($search !== null && !$personal && $this->jlIsPersonal($search)) {
			throw $this->jlBad('IP addresses and email addresses are hidden from the search. Send show_personal_data: true to look for one.');
		}
		$since = $this->jlMoment($arguments, 'since', false);
		$until = $this->jlMoment($arguments, 'until', true);
		if ($since !== null && $until !== null && $since > $until) {
			throw $this->jlBad('since is later than until.');
		}

		return ['levels' => $levels, 'search' => $search, 'since' => $since, 'until' => $until, 'personal' => $personal];
	}

	protected function jlMoment(array $arguments, string $key, bool $end): ?int
	{
		$text = $this->jlText($arguments, $key, 40);
		if ($text === null) {
			return null;
		}
		$bad = $this->jlBad($key . ' must be a date like 2026-12-31, or 2026-12-31 14:30, or 2026-12-31T14:30:00+02:00.');
		if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)(?:[T ](\d\d):(\d\d)(?::(\d\d))?\s?(Z|UTC|[+-]\d\d:\d\d)?)?$/D', $text, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
			|| (int) ($m[4] ?? 0) > 23 || (int) ($m[5] ?? 0) > 59 || (int) ($m[6] ?? 0) > 59) {
			throw $bad;
		}
		$day = $m[1] . '-' . $m[2] . '-' . $m[3];
		try {
			return (new \DateTimeImmutable(isset($m[4]) ? $day . ' ' . $m[4] . ':' . $m[5] . ':' . (($m[6] ?? '') !== '' ? $m[6] : ($end ? '59' : '00')) . ' ' . (($m[7] ?? '') !== '' ? $m[7] : 'UTC')
				: $day . ($end ? ' 23:59:59 UTC' : ' 00:00:00 UTC')))->getTimestamp();
		} catch (\Exception) {
			throw $bad;
		}
	}

	/**
	 * The latest entries that fit the filters, in the order of the file.
	 *
	 * @return array{entries: string[], older: ?int, from: int, end: int, early: bool, undated: int, no_level: int, old_at: ?int, cut: bool}
	 *         older: read on from there; from: the first byte looked at; early: time was up; undated and
	 *         no_level: entries that fit but for a date or a level; old_at: stopped there, all older than
	 *         since; cut: an entry was longer than what is looked at
	 */
	protected function jlRead(array $file, array $filters, int $limit, ?int $before, float $until, int $chars): array
	{
		$handle = $this->jlOpen($file);
		try {
			$end    = $this->jlEnd($handle, $file, $before);
			$out    = ['entries' => [], 'older' => null, 'from' => 0, 'end' => $end, 'early' => false];
			$seen   = new \ArrayObject();
			$length = 0;
			foreach ($this->jlFitting($handle, $end, $until, $filters, true, $seen) as [$offset, $text, , , $cut]) {
				$more = mb_strlen($text) - $chars;
				$text = $more > 0 ? mb_substr($text, 0, $chars) . '… [' . ($cut ? 'at least ' : '') . $more . ' more characters]' : $text . ($cut ? '… [there is more; only the first 64 KB of an entry is looked at]' : '');
				$out['entries'][] = $text;
				$length          += strlen($text);
				if (count($out['entries']) >= $limit || $length >= self::ANSWER) {
					$out['from']  = $offset;
					$out['older'] = $offset > 0 ? $offset : null;
					break;
				}
			}
			if ($this->jlStoppedAt !== null && $out['older'] === null && $out['from'] === 0) {
				$out['from']  = $this->jlStoppedAt;
				$out['early'] = true;
				if ($this->jlStoppedAt < $end) {
					$out['older'] = $this->jlStoppedAt;
				} else {
					$this->jlLimit($this->jlShow($file['file']) . ' has a line that is too long to read, so what is above it was not looked at.');
				}
			}
			$out['entries'] = array_reverse($out['entries']);

			return $out + $seen->getArrayCopy();
		} finally {
			fclose($handle);
		}
	}

	/** Say what jlRead() or jlCount() left out of one file. */
	protected function jlLeftOut(array $read, bool $levels): void
	{
		if ($levels && $read['no_level'] > 0) {
			$this->jlLimit('Entries without a level, which levels left out: ' . $read['no_level'] . '. Without levels they are shown.');
		}
		if ($read['cut']) {
			$this->jlLimit('There are lines longer than 64 KB. Only the first 64 KB of such a line is looked at.');
		}
		if ($read['old_at'] !== null) {
			$this->jlLimit('Stopped at byte ' . $read['old_at'] . ' of the file: ' . number_format(self::OLD_ENOUGH) . ' entries in a row are older than since, so what is above them was not looked at. Call again with before: ' . $read['old_at'] . ' to look there too.');
		}
	}

	/**
	 * The entries that fit the filters, the last one first. Whether one fits, and what is
	 * counted, is decided on the text as it is shown: no answer may tell what is hidden.
	 *
	 * @return \Generator<array{0: int, 1: string, 2: ?int, 3: ?string, 4: bool}> offset, text to show ('' without $texts), time, level, too long
	 */
	private function jlFitting($handle, int $end, float $until, array $filters, bool $texts, \ArrayObject $seen): \Generator
	{
		$seen->exchangeArray(['undated' => 0, 'no_level' => 0, 'old_at' => null, 'cut' => false]);
		$quick  = $this->jlQuick($filters['search']);
		$period = $filters['since'] !== null || $filters['until'] !== null;
		$old    = 0;
		foreach ($this->jlEntries($handle, $end, $until) as $entry) {
			[$offset, $text, , , $cut] = $entry;
			$length = 0;
			$time   = $this->jlTime($text, $length);
			if ($time !== null && $filters['since'] !== null) {
				$old = $time < $filters['since'] ? $old + 1 : 0;
				if ($old >= self::OLD_ENOUGH && $offset > 0) {
					$seen['old_at'] = $offset;

					return;
				}
				if ($old > 0) {
					continue;
				}
			}
			if ($filters['until'] !== null && $time !== null && $time > $filters['until']) {
				continue;
			}
			// The lines Joomla puts on top of a file have no level and no date, and need none.
			$header = $this->jlIsHeader($text);
			if ($header && ($period || $filters['levels'] !== [] || !$texts)) {
				continue;
			}
			$seen['cut'] = $seen['cut'] || $cut;
			// Without the text nothing that is shown can have it.
			if ($quick !== null && stripos($text, $quick) === false) {
				continue;
			}
			$shown = null;
			$level = $this->jlLevel($text, $at);
			if ($level !== null && ($entry[2] !== null || !preg_match('/\A(?:[\s\[\]|:\-]|PHP |[\w\-]{1,40}\.(?=[A-Z]))*\z/', substr($text, $length, max(0, $at - $length))))) {
				// Not right behind the date, so it could be a part of something hidden.
				$shown = $this->jlShownText($entry, $filters['personal']);
				$level = $this->jlLevel($shown);
			}
			if ($filters['levels'] !== [] && $level !== null && !in_array($level, $filters['levels'], true)) {
				continue;
			}
			if ($filters['search'] !== null || $texts) {
				$shown ??= $this->jlShownText($entry, $filters['personal']);
				if (trim($shown) === '' || ($filters['search'] !== null && mb_stripos($shown, $filters['search']) === false)) {
					continue;
				}
			}
			if ($filters['levels'] !== [] && $level === null) {
				$seen['no_level']++;
			} elseif ($period && $time === null) {
				$seen['undated']++;
			} else {
				yield [$offset, $texts ? $shown : '', $time, $level, $cut];
			}
		}
	}

	/** The longest part of the search text in plain letters: an entry without it needs no closer look. */
	private function jlQuick(?string $search): ?string
	{
		$parts = preg_split('/[^\x20-\x5A\x5C\x5E-\x7E]+/', (string) $search) ?: [''];
		usort($parts, static fn ($a, $b) => strlen($b) <=> strlen($a));

		return $parts[0] !== '' && stripos('[hidden key card number name email site ip]', $parts[0]) === false ? $parts[0] : null;
	}

	/**
	 * How many entries of each level, from $before or the end back to the start.
	 *
	 * @return array{0: array{entries: int, levels: array<string, int>, without_level: int, first: ?string, last: ?string, older: ?int}, 1: array} the counts, and what was left out
	 */
	protected function jlCount(array $file, array $filters, ?int $before, float $until): array
	{
		$handle = $this->jlOpen($file);
		try {
			$end    = $this->jlEnd($handle, $file, $before);
			$levels = array_fill_keys(self::LEVELS, 0);
			$all    = $without = 0;
			$first  = $last = null;
			$seen   = new \ArrayObject();
			foreach ($this->jlFitting($handle, $end, $until, $filters, false, $seen) as [, , $time, $level]) {
				$all++;
				if ($level === null) {
					$without++;
				} else {
					$levels[$level]++;
				}
				if ($time !== null) {
					$first   = $time;
					$last  ??= $time;
				}
			}
			$older = $this->jlStoppedAt;
			if ($older !== null && $older >= $end) {
				$older = null;
				$this->jlLimit($this->jlShow($file['file']) . ' has a line that is too long to read, so what is above it was not counted.');
			}

			return [['entries' => $all, 'levels' => $levels, 'without_level' => $without, 'first' => $first === null ? null : $this->jlWhen($first), 'last' => $last === null ? null : $this->jlWhen($last), 'older' => $older]
				+ ($seen['undated'] > 0 ? ['without_date' => 'Entries without a date at the start, left out because of since or until: ' . $seen['undated'] . '.'] : []), $seen->getArrayCopy()];
		} finally {
			fclose($handle);
		}
	}

	/** Where to start reading back: the end of the file, or $before. Refuses a file that is not text. */
	private function jlEnd($handle, array $file, ?int $before): int
	{
		$size = (int) fstat($handle)['size'];
		$this->jlMustBeText($handle, $file);
		if ($before !== null && $before > $size) {
			throw $this->jlBad('before is past the end of the file, which has ' . $size . ' bytes now. It may have been emptied. Leave before out to start at the end.');
		}

		return $before ?? $size;
	}

	/** Refuses compressed files, UTF-16 and other files that are not text. Some NUL bytes, as a rotated log can have, are left out when reading. */
	private function jlMustBeText($handle, array $file): void
	{
		$size = (int) fstat($handle)['size'];
		rewind($handle);
		$start = (string) fread($handle, 8192);
		$bad   = preg_match('/\A(?:\x1F\x8B|PK\x03\x04|BZh\d|\xFD7zXZ|7z\xBC\xAF|\x28\xB5\x2F\xFD|\xFF\xFE|\xFE\xFF)/', $start) === 1;
		if (!$bad && $size > 8192) {
			fseek($handle, max(8192, $size - 8192));
			$start .= (string) fread($handle, 8192);
		}
		// A long row of them is a hole in the file, not its text.
		$text  = (string) preg_replace('/\x00{16,}/', '', $start);
		$nuls  = substr_count($text, "\0");
		$signs = preg_match_all('/[\x01-\x08\x0E-\x1A\x1C-\x1F]/', $text);
		if ($bad || $nuls * 10 > strlen($text) * 3 || $signs * 50 > strlen($text)) {
			throw $this->jlBad($this->jlShow($file['file']) . ' is not a text file, so there is nothing to read in it.');
		}
	}

	/** The level in the first line, and where it stands: the first word from LEVELS or from PHP. Null without one. */
	protected function jlLevel(string $text, ?int &$at = null): ?string
	{
		$line = strstr($text, "\n", true);
		$line = $line === false ? $text : $line;
		$at   = 0;
		$found = preg_match('/(?<![A-Za-z0-9_])(?:' . implode('|', self::LEVELS) . ')(?![A-Za-z0-9_])'
			. '|(?:(?<![A-Za-z0-9_])PHP\s+|\A(?:\[[^\]]{1,60}\]\s*)?(?:<br\s*\/?>\s*)?(?:<b>)?)(?i:(' . implode('|', array_keys(self::PHP_WORDS)) . '))(?:<\/b>)?\s*:(?!:)'
			. '|(?<![A-Za-z0-9_])Uncaught(?=\s+[\w\\\\]*(?:Exception|Error|Throwable)\b|\s+(?:PHP|exception|error)\b)/', $line, $m, PREG_OFFSET_CAPTURE);
		if ($found !== 1) {
			return null;
		}
		$at = $m[1][1] ?? $m[0][1];

		return isset($m[1]) ? self::PHP_WORDS[strtolower($m[1][0])] : ($m[0][0] === 'Uncaught' ? 'ERROR' : $m[0][0]);
	}

	/** The moment an entry starts with, or null when it starts with something else. */
	protected function jlTime(string $text, int &$length = 0): ?int
	{
		$start = substr($text, 0, 80);
		if (preg_match('/^\[?(\d{4}-\d\d-\d\d)[T\s](\d\d:\d\d(?::\d\d)?)(?:[.,]\d+)?\s?(Z|UTC|[+-]\d\d:?\d\d)?/', $start, $m)) {
			$when = $m[1] . ' ' . $m[2] . ' ' . (($m[3] ?? '') !== '' ? $m[3] : 'UTC');
		} elseif (preg_match('/^\[(\d\d-[A-Z][a-z]{2}-\d{4} \d\d:\d\d:\d\d)(?:\.\d+)?(?: ([A-Za-z]+(?:[\/_+-][A-Za-z0-9_+-]+)*))?\]/', $start, $m)) {
			$when = $m[1] . ' ' . ($m[2] ?? 'UTC');
		} elseif (preg_match('/^[A-Z]{2,12}\s*\|\s*(\d{4})-?(\d\d)-?(\d\d) (\d\d:\d\d:\d\d)\s*\|/', $start, $m)) {
			$when = $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4] . ' UTC';
		} elseif (preg_match('/^\[[A-Z][a-z]{2} ([A-Z][a-z]{2} \d\d) (\d\d:\d\d:\d\d)(?:\.\d+)? (\d{4})\]/', $start, $m)) {
			$when = $m[1] . ' ' . $m[3] . ' ' . $m[2] . ' UTC';
		} else {
			return null;
		}
		$time   = @strtotime($when);
		$length = strlen($m[0]);

		return $time === false ? null : $time;
	}

	/** Does this line start an entry? A date does, and so does a line of the header Joomla puts on top. */
	private function jlStarts(string $line): bool
	{
		return match ($line[0]) {
			'#'     => !isset($line[1]) || !ctype_digit($line[1]),
			'<'     => str_starts_with($line, '<?'),
			default => preg_match('/^(?:\[?\d{4}-\d\d-\d\d[T\s]\d\d:\d\d|\[\d\d-[A-Z][a-z]{2}-\d{4} \d\d:|\[[A-Z][a-z]{2} [A-Z][a-z]{2} \d\d \d\d:|[A-Z]{2,12}\s*\|)/', $line) === 1,
		};
	}

	/** A line of the header Joomla puts on top of a file, or of PHP. */
	private function jlIsHeader(string $line): bool
	{
		return ($line[0] === '#' || $line[0] === '<') && preg_match('/\A(?:#\s*\z|#?<\?|#(?:Date|Software|Version|Fields)\b)/i', $line) === 1;
	}

	/**
	 * Entries from $end back to the start of the file, the last one first.
	 *
	 * @return \Generator<array{0: int, 1: string, 2: ?\ArrayObject, 3: int, 4: bool}> the offset an entry starts at, its text,
	 *         the text it is hidden in and its line there (for jlShownText()), and whether it was too long
	 */
	protected function jlEntries($handle, int $end, float $until): \Generator
	{
		$this->jlStoppedAt = null;
		$below             = [];
		$bytes             = 0;
		$reached           = $end;
		$under             = $this->jlUnder($handle, $end, $until);
		foreach ($this->jlLines($handle, $end) as $item) {
			if ($item === null) {
				if (microtime(true) > $until) {
					$this->jlStoppedAt = $reached;

					return;
				}
				continue;
			}
			[$offset, $line, $cut] = $item;
			if ($this->jlStarts($line)) {
				// What does not fit in one entry comes first, line by line; below a header nothing does.
				$room = $this->jlIsHeader($line) ? -1 : self::LONGEST - strlen($line);
				for ($take = 0, $size = $bytes + count($below); $take < count($below) && $size > $room; $take++) {
					$size -= strlen($below[$take][1]) + 1;
				}
				if ($take > 0) {
					$group = array_splice($below, 0, $take);
					// The line with the date is no part of these, but can say what they are. Its end is enough for that.
					$above = $room < 0 ? $below : [...$below, [$offset, substr($line, -self::NEAR_BYTES), $cut]];
					foreach ($this->jlSeparate($group, $above, $under) as $one) {
						$reached = $one[0];
						yield $one;
					}
					$under = $this->jlTop($group);
				}
				if ($below !== []) {
					$line .= "\n" . implode("\n", array_reverse(array_column($below, 1)));
					$cut   = $cut || in_array(true, array_column($below, 2), true);
				}
				$below   = [];
				$bytes   = 0;
				$reached = $offset;
				yield [$offset, $line, $under === '' ? null : new \ArrayObject(['text' => $line . "\n" . $under, 'shown' => null]), 0, $cut];
				$under = '';
				continue;
			}
			$below[] = $item;
			$bytes  += strlen($line);
			if (count($below) < self::DATELESS && $bytes <= self::LONGEST + self::NEAR_BYTES) {
				continue;
			}
			// Show the lower ones; the upper ones wait, and say what is hidden in those.
			for ($take = 0, $left = count($below); $left > 1 && ($left > self::NEAR || $bytes > self::NEAR_BYTES); $take++, $left--) {
				$bytes -= strlen($below[$take][1]);
			}
			$group = array_splice($below, 0, $take);
			foreach ($this->jlSeparate($group, $below, $under) as $one) {
				$reached = $one[0];
				yield $one;
			}
			$under = $this->jlTop($group);
		}
		yield from $this->jlSeparate($below, [], $under);
	}

	/** The upper lines of a group, for what is above them. */
	private function jlTop(array $group): string
	{
		return substr(implode("\n", array_reverse(array_column(array_slice($group, -20), 1))), 0, 8192);
	}

	/**
	 * Lines as entries of their own. They share their text with the lines above and below
	 * them, because what to hide can go over a few lines.
	 */
	private function jlSeparate(array $lines, array $above, string $under): \Generator
	{
		$all    = [...$lines, ...$above];
		$shared = new \ArrayObject(['text' => implode("\n", array_reverse(array_column($all, 1))) . ($under === '' ? '' : "\n" . $under), 'shown' => null]);
		$last   = count($all) - 1;
		foreach ($lines as $i => [$offset, $line, $cut]) {
			yield [$offset, $line, $shared, $last - $i, $cut];
		}
	}

	/**
	 * The next lines below $end, up to the next date: what is above $end can be a part of the
	 * same text. When $end is in the middle of a line, they start with that whole line.
	 */
	private function jlUnder($handle, int $end, float $until): string
	{
		if ($end >= (int) fstat($handle)['size']) {
			return '';
		}
		for ($from = $end; $from > 0 && microtime(true) < $until; $from -= $size) {
			$size = min(self::BLOCK, $from);
			fseek($handle, $from - $size);
			$last = strrpos((string) stream_get_contents($handle, $size), "\n");
			if ($last !== false) {
				$from += $last + 1 - $size;
				break;
			}
		}
		fseek($handle, $from);
		$lines = [];
		foreach (explode("\n", str_replace("\0", '', (string) stream_get_contents($handle, 8192))) as $line) {
			$line = rtrim($line);
			if ($line !== '' && $this->jlStarts($line) || count($lines) >= 20) {
				break;
			}
			if ($line !== '') {
				$lines[] = $line;
			}
		}

		return implode("\n", $lines);
	}

	/** An entry from jlEntries() without what has to be hidden. */
	private function jlShownText(array $entry, bool $personal): string
	{
		[, $text, $shared, $row] = $entry;
		if ($shared === null) {
			return $this->jlMask($text, $personal);
		}
		$shared['shown'] ??= explode("\n", $this->jlMask($shared['text'], $personal));

		return count($shared['shown']) === substr_count($shared['text'], "\n") + 1 ? implode("\n", array_slice($shared['shown'], $row, substr_count($text, "\n") + 1)) : self::UNCHECKED;
	}

	/**
	 * Lines that are not empty, from $end back to the start, with their offset and whether
	 * they were too long; null between two blocks. A part of a line at $end is left out: it
	 * could be a part of something to hide.
	 */
	private function jlLines($handle, int $end): \Generator
	{
		$partly = false;
		if ($end > 0 && $end < (int) fstat($handle)['size']) {
			fseek($handle, $end - 1);
			$partly = fread($handle, 1) !== "\n";
		}
		$rest = '';
		while ($end > 0) {
			$size = min(self::BLOCK, $end);
			$end -= $size;
			fseek($handle, $end);
			$block = (string) stream_get_contents($handle, $size);
			$nuls  = str_contains($block, "\0");
			$lines = explode("\n", $block);
			$last  = count($lines) - 1;
			if ($last > 0) {
				$offset = $end + strlen($block);
				for ($i = $last; $i > 0; $i--) {
					$offset -= strlen($lines[$i]);
					$line    = $nuls ? str_replace("\0", '', $lines[$i]) : $lines[$i];
					$line    = $this->jlStart($i === $last ? $line . $rest : $line, $cut);
					if ($partly) {
						$partly = false;
					} elseif ($line !== '') {
						yield [$offset, $line, $cut];
					}
					$offset--;
				}
				$rest = '';
			}
			$rest = substr(($nuls ? str_replace("\0", '', $lines[0]) : $lines[0]) . $rest, 0, self::LONGEST + 1);
			yield null;
		}
		$line = $this->jlStart(str_starts_with($rest, "\xEF\xBB\xBF") ? substr($rest, 3) : $rest, $cut);
		if (!$partly && $line !== '') {
			yield [0, $line, $cut];
		}
	}

	/** Text without the spaces at its end. Of a very long one the start, up to a space. */
	private function jlStart(string $text, ?bool &$cut = null): string
	{
		$cut = strlen($text) > self::LONGEST;

		return rtrim($cut ? (string) preg_replace('/\S{1,4096}\z/', '', substr($text, 0, self::LONGEST)) : $text);
	}
}
