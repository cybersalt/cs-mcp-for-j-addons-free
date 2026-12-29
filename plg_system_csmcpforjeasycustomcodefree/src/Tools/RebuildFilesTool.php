<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class RebuildFilesTool extends EasycustomcodeToolBase
{
	/** Work for one call: about 20 LESS codes of 20 KB. JavaScript counts for less. */
	private const PART = 400000;

	public function getName(): string { return 'rebuild_easycustomcode_files'; }

	public function getDescription(): string
	{
		return 'Save CSS and JavaScript assets again without changing their code. Use it when the generated files are missing or hold other text than Easy Custom Code wrote, for example after moving the site, or to apply the minify options to codes that were saved before. Without ids it takes all of them. Many codes are done in parts, by id: when the answer has next_cursor, call it again with that cursor. Asks for a yes when visitors would get other text than now. One code that cannot be compiled stops the part it is in; leave it out with ids then.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50],
			'cursor'  => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'next_cursor of the answer before. Only assets with a higher id are looked at.'],
			'confirm' => ['type' => 'boolean', 'default' => false],
		]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$before = $this->ecRows();
		$cursor = $this->ecInt($arguments, 'cursor', 0, 4294967295) ?? 0;
		$ids    = array_key_exists('ids', $arguments) ? $this->ecIds($arguments) : array_keys(array_filter($before, static fn ($row) => in_array($row['type'], ['css', 'js'], true)));
		foreach ($ids as $id) {
			$row = $this->ecRow($before, $id);
			if (!in_array($row['type'], ['css', 'js'], true)) {
				throw $this->ecBad(ucfirst($this->ecName($row)) . ' is of type ' . $row['type'] . '. Only css and js have files.');
			}
		}
		$ids = array_values(array_filter($ids, static fn ($id) => $id > $cursor));
		sort($ids);
		if ($ids === []) {
			return ToolResult::json(['done' => 'Nothing to do: ' . ($cursor > 0 ? 'there is no CSS or JavaScript asset left after ' . $cursor . '.' : 'there is no CSS or JavaScript asset.'), 'checked' => 0]);
		}
		// The size of a part depends on the codes only, so the question and the yes are about the same assets.
		$part = [];
		$work = 0;
		foreach ($ids as $id) {
			$work += $before[$id]['type'] === 'css' ? max(16000, strlen($before[$id]['code'])) : max(1000, intdiv(strlen($before[$id]['code']), 8));
			if ($part !== [] && $work > self::PART) {
				break;
			}
			$part[] = $id;
		}
		$after = $before;
		$save  = [];
		$spent = 0.0;
		foreach ($part as $no => $id) {
			$began = microtime(true);
			$new   = $this->ecPrepare($before[$id]);
			$took  = microtime(true) - $began;
			if ($this->ecOutdated($before[$id], $new) !== null) {
				$after[$id] = $new;
				$save[]     = $new;
				$spent     += $took;
			}
			// Saving compiles once more, so that much has to be left.
			if ($this->ecTimeLeft() < $spent * 1.5 + ($no + 1 < count($part) ? $took : 0)) {
				throw $this->ecBad('This server is too slow to do ' . count($part) . ' assets in one call. Send ids with about ' . max(1, intdiv($no + 1, 2)) . ' at a time, for example [' . implode(', ', array_slice($part, 0, max(1, intdiv($no + 1, 2)))) . '].');
			}
		}
		$left = count($ids) - count($part);
		$more = $left === 0 ? [] : ['next_cursor' => end($part), 'next' => $left . ' more asset' . ($left === 1 ? '' : 's') . ' to look at. Call rebuild_easycustomcode_files again with cursor: ' . end($part) . (array_key_exists('ids', $arguments) ? ' and the same ids' : '') . '.'];
		if ($save === []) {
			return ToolResult::json(['done' => 'Nothing to do' . ($left === 0 ? '' : ' in this part') . ': every file is there, holds the right text and is up to date.', 'checked' => count($part)] + $more);
		}
		$done  = $this->ecApply($arguments, $before, $after, function () use ($save): array {
			foreach ($save as $row) {
				$this->ecStore($row);
			}

			return [];
		}, [], $left === 0 ? [] : ['This is about the first ' . count($part) . ' of ' . count($ids) . ' assets; the answer says how to go on.']);
		$files = [];
		foreach ($save as $row) {
			$file    = $this->ecFile($done['rows'][$row['id']]);
			$files[] = ['id' => $row['id'], 'characters' => mb_strlen($row['compiled']), 'sent_as' => ['file' => 'a file', 'inline' => 'text in the page: the file could not be written', 'changed' => 'a file that still holds other text: it could not be written'][$file ?? ''] ?? 'nothing, the code is empty']
				+ (isset($row['notices']) ? ['notices' => $row['notices']] : []);
		}

		return ToolResult::json(['done' => 'Saved again: ' . count($save) . ' of ' . count($part) . '.', 'assets' => $files] + $more + $this->ecOutcome($done));
	}
}
