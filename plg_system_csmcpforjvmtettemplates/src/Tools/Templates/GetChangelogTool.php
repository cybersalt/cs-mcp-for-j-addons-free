<?php
/**
 * @package     MCP for VMT + ET Templates
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * Pull the changelog out of the manifest.
 *
 * VMT and ET templates carry their changelog as HTML inside the
 * `<description>` CDATA of templateDetails.xml — HTML, inside CDATA, inside
 * XML, inside a 130 KB file. Getting at it by hand is tedious enough that
 * nobody does it, which is how a release ships with `<version>` saying one
 * thing and the changelog's newest entry saying another.
 *
 * The parse is heuristic and says so. Headings are matched for a version-like
 * token and an optional date; anything that does not match is reported as an
 * unparsed heading rather than dropped, so a caller can see what was skipped.
 */
final class GetChangelogTool extends AbstractTool
{
	use VmtetBootTrait;

	/** Bound on how much of a changelog entry's body is returned. */
	private const BODY_PREVIEW = 600;

	public function getName(): string { return 'get_vmtet_changelog'; }

	public function getDescription(): string
	{
		return 'Extract the changelog from a VMT/ET template\'s templateDetails.xml as structured entries. '
			. 'These templates embed their changelog as HTML inside the <description> CDATA block, which on '
			. 'QStore is most of a 130 KB manifest — it is genuinely awkward to read by hand. '
			. 'Returns entries with version, date, heading text and a body preview, newest first as they '
			. 'appear in the manifest, plus manifest_version and a version_matches_changelog flag. '
			. 'A mismatch between <version> and the newest changelog entry means a botched release: the '
			. 'changelog is injected by an automated pipeline (QStore\'s manifest carries the marker '
			. 'comment <!-- cwlt-20260722 -->) and that pipeline can and does drift out of step with the '
			. 'version bump. '
			. 'The parse is heuristic — headings without a recognisable version token are returned '
			. 'separately under unparsed_headings rather than silently dropped. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['element'],
			'properties' => [
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/, e.g. "qstore". From '
						. 'list_vmtet_templates.',
				],
				'limit' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 200,
					'description' => 'Maximum entries to return, newest first. Default 20.',
				],
				'include_body' => [
					'type'        => 'boolean',
					'description' => 'Include a text preview of each entry\'s body. Default true.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor);

		$element = $this->vmtetAssertElement($this->requireString($arguments, 'element'));

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$manifest = $this->vmtetReadManifest($element);

		if ($manifest === null) {
			return ToolResult::error('templates/' . $element . '/templateDetails.xml is missing or unreadable.');
		}

		$description = $this->vmtetReadDescription($element);

		if (trim($description) === '') {
			return ToolResult::json([
				'ok'               => true,
				'element'          => $element,
				'manifest_version' => $manifest['version'],
				'entries'          => [],
				'count'            => 0,
				'note'             => 'The manifest has no <description> block, so there is no embedded '
					. 'changelog to extract. Some older builds ship without one.',
			]);
		}

		$limit       = max(1, min(200, (int) ($arguments['limit'] ?? 20)));
		$includeBody = (bool) ($arguments['include_body'] ?? true);

		$parsed = $this->parseHeadings($description);

		$entries = \array_slice($parsed['entries'], 0, $limit);

		if (!$includeBody) {
			$entries = array_map(static function (array $entry): array {
				unset($entry['body_preview'], $entry['body_bytes']);

				return $entry;
			}, $entries);
		}

		$newest = $parsed['entries'][0]['version'] ?? null;
		$matches = $newest !== null
			&& $manifest['version_normalised'] !== null
			&& version_compare($newest, $manifest['version_normalised'], '==');

		return ToolResult::json([
			'ok'                        => true,
			'element'                   => $element,
			'manifest_version'          => $manifest['version'],
			'manifest_version_normalised' => $manifest['version_normalised'],
			'newest_changelog_version'  => $newest,
			'version_matches_changelog' => $newest === null ? null : $matches,
			'count'                     => \count($entries),
			'total_parsed'              => \count($parsed['entries']),
			'entries'                   => $entries,
			'unparsed_headings'         => \array_slice($parsed['unparsed'], 0, 40),
			'description_bytes'         => \strlen($description),
			'warning'                   => $newest !== null && !$matches
				? 'The manifest says version "' . $manifest['version'] . '" but the newest changelog entry '
					. 'is "' . $newest . '". One of the two was not updated during the release. Joomla and '
					. 'the update server both key on <version>, so that is what governs — but the mismatch '
					. 'means the release pipeline did not run cleanly and the shipped files may not be what '
					. 'the changelog describes.'
				: null,
			'method' => 'Headings (h1-h6 and <p class="version">) inside the <description> CDATA are scanned '
				. 'for a dotted version token and an optional date; the text between one heading and the '
				. 'next becomes the body. This is a heuristic over hand-written HTML, not a parse of a '
				. 'structured format.',
		]);
	}

	/**
	 * @return array{entries:array<int,array<string,mixed>>, unparsed:array<int,string>}
	 */
	private function parseHeadings(string $html): array
	{
		$pattern = '#<(h[1-6]|p)\b([^>]*)>(.*?)</\1\s*>#is';

		if (preg_match_all($pattern, $html, $matches, \PREG_OFFSET_CAPTURE | \PREG_SET_ORDER) === false) {
			return ['entries' => [], 'unparsed' => []];
		}

		$entries  = [];
		$unparsed = [];

		foreach ($matches as $index => $match) {
			$tag        = strtolower($match[1][0]);
			$attributes = $match[2][0];
			$text       = $this->toText($match[3][0]);
			$offset     = (int) $match[0][1];
			$length     = \strlen($match[0][0]);

			// A <p> only counts as a heading when it is the version paragraph
			// these manifests use; otherwise every body paragraph would be
			// treated as an entry.
			if ($tag === 'p' && stripos($attributes, 'version') === false) {
				continue;
			}

			if ($text === '') {
				continue;
			}

			if (preg_match('/\b(\d+(?:\.\d+){1,3})\b/', $text, $versionMatch) !== 1) {
				$unparsed[] = $text;
				continue;
			}

			$bodyStart = $offset + $length;
			$bodyEnd   = $this->nextHeadingOffset($matches, $index, \strlen($html));
			$body      = $this->toText(substr($html, $bodyStart, max(0, $bodyEnd - $bodyStart)));

			$entries[] = [
				'version'      => $versionMatch[1],
				'date'         => $this->extractDate($text),
				'heading'      => $text,
				'body_bytes'   => \strlen($body),
				'body_preview' => \strlen($body) > self::BODY_PREVIEW
					? substr($body, 0, self::BODY_PREVIEW) . '…'
					: $body,
			];
		}

		return ['entries' => $entries, 'unparsed' => $unparsed];
	}

	/**
	 * Offset of the next heading-like match after $index, or end of document.
	 *
	 * @param array<int,array<int,array{0:string,1:int}>> $matches
	 */
	private function nextHeadingOffset(array $matches, int $index, int $documentLength): int
	{
		$total = \count($matches);

		for ($i = $index + 1; $i < $total; $i++) {
			$tag        = strtolower($matches[$i][1][0]);
			$attributes = $matches[$i][2][0];

			if ($tag === 'p' && stripos($attributes, 'version') === false) {
				continue;
			}

			return (int) $matches[$i][0][1];
		}

		return $documentLength;
	}

	private function extractDate(string $text): ?string
	{
		// The observed shapes are "5.4.8 — 2026-08-18" and "5.4.0.2 — 22.07.2026".
		if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $text, $m) === 1) {
			return $m[1];
		}

		if (preg_match('#\b(\d{1,2}[./-]\d{1,2}[./-]\d{4})\b#', $text, $m) === 1) {
			return $m[1];
		}

		return null;
	}

	private function toText(string $html): string
	{
		$text = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html);
		$text = (string) preg_replace('#<br\s*/?>|</(p|li|div|h[1-6])>#i', "\n", $text);
		$text = strip_tags($text);
		$text = html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
		$text = (string) preg_replace('/[ \t]+/', ' ', $text);
		$text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

		return trim($text);
	}
}
