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
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\Overrides\OverrideMapTrait;
use Cybersalt\Plugin\System\Csmcpforjvmtettemplates\Tools\VmtetBootTrait;
use Joomla\CMS\User\User;

/**
 * Read a file out of a VMT/ET template at the legacy path, `.php` included.
 *
 * Reading `.php` is the entire point here: every one of the fifteen VirtueMart
 * overrides a VMT template ships is a `.php` file, and you cannot judge
 * whether one has rotted without seeing it. Reading is not the dangerous
 * direction — writing is, and that lives in write_vmtet_template_file behind
 * an explicit flag.
 *
 * When the file being read IS an override, the response also carries what it
 * shadows and the drift verdict, because the next question after "what does
 * this say" is always "and is it still current".
 */
final class ReadTemplateFileTool extends AbstractTool
{
	use VmtetBootTrait;
	use OverrideMapTrait;

	private const DEFAULT_MAX_BYTES = 200000;
	private const HARD_MAX_BYTES    = 1000000;

	/** Enough of the head to catch a null byte in any realistic binary format. */
	private const SNIFF_BYTES = 8192;

	public function getName(): string { return 'read_vmtet_template_file'; }

	public function getDescription(): string
	{
		return 'Read a text file from inside a VMT/ET template at templates/<element>/<path>, including '
			. '.php — e.g. "html/com_virtuemart/user/edit_address.php", "css/template.css", "index.php". '
			. 'THIS EXISTS BECAUSE core cs-mcp-for-j\'s read_template_file cannot reach these files. It '
			. 'resolves under media/templates/<client>/<template>/ (TemplateFilePathTrait.php:161-165), '
			. 'and VMT/ET templates install to the legacy templates/<element>/ path with no <media> '
			. 'element in their manifest, so that directory does not exist and the core tool throws '
			. '"Template not installed at this path". '
			. 'When the path is an override under html/, the response also reports the core file it '
			. 'shadows and the drift verdict for it, so you are not reading a stale file without knowing. '
			. 'Binary files are refused with their size and detected type rather than returned as '
			. 'mojibake. Output is capped by max_bytes (default ' . self::DEFAULT_MAX_BYTES . ', maximum '
			. self::HARD_MAX_BYTES . '); size_bytes always reports the real file size. '
			. 'Scoped to VMT/ET templates on purpose — it will refuse any other template folder, which is '
			. 'what keeps a .php reader from being a general filesystem capability. Read-only.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['element', 'path'],
			'properties' => [
				'element' => [
					'type'        => 'string',
					'description' => 'Template folder name under templates/, e.g. "qstore".',
				],
				'path' => [
					'type'        => 'string',
					'description' => 'File path relative to the template root, e.g. '
						. '"html/com_virtuemart/productdetails/default.php".',
				],
				'max_bytes' => [
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::HARD_MAX_BYTES,
					'description' => 'Maximum bytes of content to return. Default '
						. self::DEFAULT_MAX_BYTES . '.',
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

		$relative = ltrim(str_replace('\\', '/', $this->requireString($arguments, 'path')), '/');
		$absolute = $this->vmtetResolvePath($element, $relative);

		if (is_dir($absolute)) {
			return ToolResult::error(
				'templates/' . $element . '/' . $relative . ' is a folder. Use '
				. 'list_vmtet_template_files to list it.'
			);
		}

		if (!is_file($absolute)) {
			return ToolResult::error(
				'File not found: templates/' . $element . '/' . $relative . '. Run '
				. 'list_vmtet_template_files to see what is actually there.'
			);
		}

		$size = (int) filesize($absolute);

		if ($this->looksBinary($absolute)) {
			return ToolResult::error(
				'templates/' . $element . '/' . $relative . ' is a binary file (' . $size . ' bytes, looks '
				. 'like ' . $this->guessType($absolute, $relative) . ') — a null byte was found in the '
				. 'first ' . self::SNIFF_BYTES . ' bytes. This tool returns text only.'
			);
		}

		$maxBytes = max(1, min(self::HARD_MAX_BYTES, (int) ($arguments['max_bytes'] ?? self::DEFAULT_MAX_BYTES)));
		$content  = (string) file_get_contents($absolute, false, null, 0, $maxBytes);

		$payload = [
			'ok'             => true,
			'element'        => $element,
			'path'           => $relative,
			'site_path'      => 'templates/' . $element . '/' . $relative,
			'size_bytes'     => $size,
			'returned_bytes' => \strlen($content),
			'truncated'      => $size > \strlen($content),
			'max_bytes'      => $maxBytes,
			'modified'       => date('c', (int) filemtime($absolute)),
			'sha256'         => (string) @hash_file('sha256', $absolute),
			'is_php'         => strtolower(pathinfo($relative, \PATHINFO_EXTENSION)) === 'php',
			'content'        => $content,
		];

		if (str_starts_with($relative, 'html/')) {
			$map     = $this->vmtetMapOverrideToCore($relative);
			$verdict = $this->vmtetClassifyOverride($absolute, $map);

			$payload['override'] = [
				'is_override'        => true,
				'shadows'            => $map['core_path'],
				'mapping_confidence' => $map['confidence'],
			] + $verdict;
		}

		return ToolResult::json($payload + $this->vmtetCoreGapNotice());
	}

	/**
	 * Null-byte sniff. Crude, but it is what every editor uses and it never
	 * false-positives on the UTF-8 text a template actually contains.
	 */
	private function looksBinary(string $absolute): bool
	{
		$handle = @fopen($absolute, 'rb');

		if ($handle === false) {
			return false;
		}

		$head = (string) fread($handle, self::SNIFF_BYTES);
		fclose($handle);

		return str_contains($head, "\0");
	}

	/**
	 * Best-effort type name for the refusal message. finfo is not guaranteed
	 * to be loaded on shared hosting, so fall back to the extension.
	 */
	private function guessType(string $absolute, string $relative): string
	{
		if (\function_exists('finfo_open')) {
			$finfo = @finfo_open(\FILEINFO_MIME_TYPE);

			if ($finfo !== false) {
				$mime = @finfo_file($finfo, $absolute);
				finfo_close($finfo);

				if (\is_string($mime) && $mime !== '') {
					return $mime;
				}
			}
		}

		$extension = strtolower(pathinfo($relative, \PATHINFO_EXTENSION));

		return $extension === '' ? 'an unknown binary format' : 'a .' . $extension . ' file';
	}
}
