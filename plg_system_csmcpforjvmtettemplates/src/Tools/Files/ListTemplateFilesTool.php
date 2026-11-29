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
 * List files inside a VMT/ET template at the legacy path.
 *
 * Exists because core cs-mcp-for-j's list_template_files resolves under
 * `media/templates/<client>/<template>/` (TemplateFilePathTrait.php:161-165)
 * and additionally rebuilds that media prefix by hand when reporting paths
 * (ListTemplateFilesTool.php:66, :97). VMT and ET templates have no
 * media/templates directory at all — their manifests declare no `<media>`
 * element — so the core tool cannot list a single file in one of them.
 *
 * That is a gap in core, not a feature of this add-on. See the notice in every
 * response.
 */
final class ListTemplateFilesTool extends AbstractTool
{
	use VmtetBootTrait;

	private const DEFAULT_MAX_DEPTH = 2;
	private const ENTRY_CAP         = 3000;

	/** Canonical template folder for the walk's containment check. */
	private string $templateBase = '';

	public function getName(): string { return 'list_vmtet_template_files'; }

	public function getDescription(): string
	{
		return 'List files and folders inside a VMT/ET template at templates/<element>/<path>. '
			. 'THIS EXISTS BECAUSE core cs-mcp-for-j\'s list_template_files cannot see these templates at '
			. 'all: it resolves under media/templates/<client>/<template>/ '
			. '(TemplateFilePathTrait.php:161-165), and VMT/ET templates install to the legacy '
			. 'templates/<element>/ path with no <media> element in their manifest, so that directory '
			. 'never exists. The core tool fails with "Template not installed at this path". '
			. 'A VMT template declares css/, fonts/, html/, images/, language/, js/ and utils/. ET is the '
			. 'same minus fonts/, sometimes plus fields/. Note that utils/ appears to be going away on the '
			. 'Joomla 6 line — ET/Omega 6.1.0 ships fields/ and no utils/ — so do not assume it is there. '
			. 'Depth defaults to ' . self::DEFAULT_MAX_DEPTH . '; raise it to walk deeper, but a full '
			. 'recursive listing of a template with an images library is large. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['element'],
			'properties' => [
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/, e.g. "qstore".',
				],
				'path' => [
					'type'        => 'string',
					'description' => 'Folder within the template to list, e.g. "html/com_virtuemart". '
						. 'Empty or omitted lists the template root.',
				],
				'depth' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 8,
					'description' => 'How many levels to descend. Default ' . self::DEFAULT_MAX_DEPTH . '.',
				],
				'extension' => [
					'type'        => 'string',
					'description' => 'Return only files with this extension, e.g. "php" or "css". Folders '
						. 'are still returned so the tree stays navigable.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->vmtetRequire($actor, 'core.admin');

		$element = $this->vmtetAssertElement($this->requireString($arguments, 'element'));

		if (($refusal = $this->vmtetRequireVendorTemplate($element)) !== null) {
			return $refusal;
		}

		$relative = ltrim(str_replace('\\', '/', (string) ($arguments['path'] ?? '')), '/');
		$absolute = $this->vmtetResolvePath($element, $relative);

		if (!is_dir($absolute)) {
			return ToolResult::error(
				'templates/' . $element . '/' . $relative . ' is not a folder. Use '
				. 'read_vmtet_template_file to read a file.'
			);
		}

		$depth     = max(1, min(8, (int) ($arguments['depth'] ?? self::DEFAULT_MAX_DEPTH)));
		$extension = strtolower(trim((string) ($arguments['extension'] ?? '')));

		$entries   = [];
		$truncated = false;

		$this->templateBase = (string) realpath($this->vmtetTemplatePath($element));

		$this->walk($absolute, $absolute, $relative, $depth, $extension, $entries, $truncated);

		usort($entries, static function (array $a, array $b): int {
			if ($a['type'] !== $b['type']) {
				return $a['type'] === 'dir' ? -1 : 1;
			}

			return strnatcasecmp((string) $a['path'], (string) $b['path']);
		});

		$manifest = $this->vmtetReadManifest($element);

		return ToolResult::json([
			'ok'         => true,
			'element'    => $element,
			'path'       => $relative,
			'site_path'  => rtrim('templates/' . $element . '/' . $relative, '/'),
			'depth'      => $depth,
			'count'      => \count($entries),
			'truncated'  => $truncated,
			'entries'    => $entries,
			'declared_folders' => $manifest['declared_folders'] ?? [],
			'note'       => $relative === '' && $manifest !== null
				? 'declared_folders is what templateDetails.xml <files> claims ships with this template. A '
					. 'folder declared but absent means a half-extracted upload; check_vmtet_health reports '
					. 'that comparison directly.'
				: null,
		] + $this->vmtetCoreGapNotice());
	}

	/**
	 * @param array<int,array<string,mixed>> $entries
	 */
	private function walk(
		string $absolute,
		string $root,
		string $rootRelative,
		int $depth,
		string $extension,
		array &$entries,
		bool &$truncated
	): void {
		if ($depth < 1 || $truncated) {
			return;
		}

		$names = @scandir($absolute);

		if ($names === false) {
			return;
		}

		sort($names, \SORT_NATURAL | \SORT_FLAG_CASE);

		foreach ($names as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			if (\count($entries) >= self::ENTRY_CAP) {
				$truncated = true;

				return;
			}

			$path     = $absolute . \DIRECTORY_SEPARATOR . $entry;
			$relative = ltrim(str_replace('\\', '/', substr($path, \strlen($root))), '/');
			$full     = $rootRelative === '' ? $relative : $rootRelative . '/' . $relative;

			// A symlink pointing out of the template is not part of it: leave it out.
			if (!$this->vmtetPathInsideTemplate($path, $this->templateBase)) {
				continue;
			}

			if (is_dir($path)) {
				$entries[] = [
					'type' => 'dir',
					'path' => $full,
					'name' => $entry,
				];

				$this->walk($path, $root, $rootRelative, $depth - 1, $extension, $entries, $truncated);

				continue;
			}

			$fileExtension = strtolower(pathinfo($entry, \PATHINFO_EXTENSION));

			if ($extension !== '' && $fileExtension !== $extension) {
				continue;
			}

			$entries[] = [
				'type'       => 'file',
				'path'       => $full,
				'name'       => $entry,
				'extension'  => $fileExtension,
				'size_bytes' => (int) @filesize($path),
				'modified'   => date('c', (int) @filemtime($path)),
			];
		}
	}
}
