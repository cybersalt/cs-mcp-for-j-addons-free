<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Http\HttpFactory;
use Joomla\Filesystem\Folder;

/**
 * EngageBox's template library: a list fetched from the maker's template server
 * and kept in media/com_rstbox/templates, with the favourites next to it. The same
 * files and addresses as EngageBox's own library screen uses; an address is never
 * taken from an argument.
 */
trait TemplatesTrait
{
	private function tplFolder(): string
	{
		return JPATH_ROOT . '/media/com_rstbox/templates';
	}

	/** @return array{templates: array, fetched: string}|null */
	private function tplList(): ?array
	{
		$file = $this->tplFolder() . '/templates.json';
		$data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
		if (!is_array($data['templates'] ?? null)) {
			return null;
		}

		return [
			'templates' => array_values(array_filter($data['templates'], static fn ($t) => is_array($t) && (int) ($t['id'] ?? 0) > 0)),
			'fetched'   => gmdate('Y-m-d H:i', (int) filemtime($file)) . ' UTC',
		];
	}

	/** @return array<int, true> */
	private function tplFavorites(): array
	{
		$file = $this->tplFolder() . '/favorites.json';
		$data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

		return is_array($data) ? array_filter($data) : [];
	}

	private function tplOut(array $t, array $favorites): array
	{
		$names = function (mixed $v): array {
			$out = [];
			foreach (is_array($v) ? $v : (is_string($v) ? explode(',', $v) : []) as $x) {
				if (is_string($x) && ($x = $this->tplClean($x)) !== '') {
					$out[] = $x;
				}
			}

			return $out;
		};
		$fields = is_array($t['fields'] ?? null) ? $t['fields'] : [];
		$plain  = fn (mixed $v): string => is_scalar($v) ? $this->tplClean((string) $v) : '';
		$needs  = [];
		foreach (is_array($fields['templates-external-extensions'] ?? null) ? $fields['templates-external-extensions'] : [] as $x) {
			if (is_array($x) && ($name = $plain($x['name'] ?? '')) !== '') {
				$needs[] = trim($name . ' ' . $plain($x['version'] ?? ''));
			}
		}

		return array_filter([
			'id'         => (int) $t['id'],
			'title'      => $plain($t['title'] ?? ''),
			'categories' => $names($t['category'] ?? ''),
			'goals'      => $names($t['filters']['goal'] ?? ''),
			'needs_pro'  => !empty($t['is_pro']),
			'favorite'   => isset($favorites[(int) $t['id']]),
			'needs_joomla'     => $plain($fields['templates-minimum-joomla-version'] ?? ''),
			'needs_engagebox'  => $plain($fields['templates-minimum-extension-version'] ?? ''),
			'needs_extensions' => $needs,
			'note'       => $plain($fields['templates-note'] ?? ''),
		], static fn ($v, $k) => ($v !== '' && $v !== []) || in_array($k, ['title', 'categories', 'goals'], true), ARRAY_FILTER_USE_BOTH);
	}

	/** Text from the server, as plain text, without the download key. */
	private function tplClean(string $text, string $secret = ''): string
	{
		if ($secret !== '') {
			$text = str_replace([$secret, rawurlencode($secret)], '***', $text);
		}

		return mb_substr(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, 500);
	}

	/** $url is built from the framework's own constants. */
	private function tplFetch(string $url, string $secret = ''): array
	{
		$host = (string) parse_url($url, PHP_URL_HOST);
		try {
			$answer = $this->ebQuiet(static fn () => HttpFactory::getHttp()->get($url, ['Accept' => 'application/json'], 30));
		} catch (\Throwable $e) {
			throw new McpException(-32603, "The template server $host could not be reached: " . $this->ebShow($this->tplClean($e->getMessage(), $secret)));
		}
		$body = (string) $answer->body;
		$data = strlen($body) <= 8388608 ? json_decode($body, true) : null;
		if ((int) $answer->code !== 200 || !is_array($data)) {
			throw new McpException(-32603, "The template server $host gave no usable answer (HTTP " . (int) $answer->code . '). Nothing was changed.');
		}

		return $data;
	}

	private function tplWrite(string $file, mixed $data): void
	{
		$folder = $this->tplFolder();
		if ((!is_dir($folder) && !Folder::create($folder)) || file_put_contents("$folder/$file", (string) json_encode($data), LOCK_EX) === false) {
			throw new McpException(-32603, "The file media/com_rstbox/templates/$file could not be written. Check the folder's permissions.");
		}
	}
}
