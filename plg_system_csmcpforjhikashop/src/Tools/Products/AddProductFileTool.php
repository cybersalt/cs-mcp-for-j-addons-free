<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Products;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * Upload a product image or a downloadable file (base64). Stored with
 * HikaShop's own class.file storeContent() (its allowed-extension list, no
 * PHP / HTML / scripts, SVGs sanitised) and registered with class.file save().
 */
final class AddProductFileTool extends AbstractTool
{
	use HikashopBootTrait;
	use ProductsTrait;

	private const MAX_BYTES = 20 * 1024 * 1024;

	/**
	 * Refused whatever HikaShop's allowed-extension settings say (a changed
	 * setting must never let a file the web server runs or a browser renders
	 * as a page into the upload folder). Checked on every part of the name, so
	 * "x.php.jpg" is refused too.
	 */
	private const NEVER = [
		'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phtm', 'pht', 'phps', 'phar', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp',
		'htaccess', 'htpasswd', 'html', 'htm', 'xhtml', 'shtml', 'shtm', 'xht', 'svgz',
	];

	public function getName(): string { return 'add_hikashop_product_file'; }

	public function getDescription(): string
	{
		return 'Add an image (kind "image") or a downloadable file sold with the product (kind "file") to a HikaShop product or variant. '
			. 'content_base64 is the file itself (at most 20 MB). HikaShop\'s own upload rules apply: only the extensions in its '
			. 'Configuration (allowed images / allowed files), and never PHP or other server scripts, HTML pages or server settings files whatever those say; SVG images are sanitised. Images must really be images. '
			. 'Returns the file_id.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'product_id'     => ['type' => 'integer'],
				'kind'           => ['type' => 'string', 'enum' => ['image', 'file']],
				'file_name'      => ['type' => 'string', 'description' => 'File name with extension, e.g. "red-shirt.jpg".'],
				'content_base64' => ['type' => 'string'],
				'title'          => ['type' => 'string', 'description' => 'Shown name (file_name column). Default: the file name.'],
				'description'    => ['type' => 'string'],
				'free_download'  => ['type' => 'boolean', 'description' => 'kind file: downloadable without buying.'],
				'download_limit' => ['type' => 'integer', 'description' => 'kind file: downloads allowed per purchase (0 = HikaShop\'s default).'],
			],
			'required'             => ['product_id', 'kind', 'file_name', 'content_base64'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'product', 'manage', function () use ($arguments): array {
			$pid  = (int) $arguments['product_id'];
			$this->hkRequireProduct($pid, ['main', 'variant']);
			$kind = (string) $arguments['kind'];
			$b64  = (string) $arguments['content_base64'];

			if (\strlen($b64) > (int) ceil(self::MAX_BYTES / 3) * 4 + 8) {
				return ['ok' => false, 'error' => 'The file is larger than 20 MB. Nothing was stored.'];
			}

			$content = base64_decode(preg_replace('/^data:[^,]*,/', '', $b64) ?? '', true);

			if ($content === false || $content === '') {
				return ['ok' => false, 'error' => 'content_base64 is not valid base64. Nothing was stored.'];
			}

			$name = basename(str_replace('\\', '/', (string) $arguments['file_name']));

			// Some servers drop trailing dots and spaces ("x.php ." is x.php there).
			if (preg_match('/[[:cntrl:]]|\s$|\.$/u', $name)) {
				return ['ok' => false, 'error' => 'file_name "' . $name . '": no control characters, and no space or dot at the end. Nothing was stored.'];
			}

			$ext   = strtolower(pathinfo($name, PATHINFO_EXTENSION));
			$parts = array_map(static fn (string $p): string => strtolower(trim($p)), \array_slice(explode('.', $name), 1));

			if ($name === '' || str_starts_with($name, '.') || array_intersect($parts, self::NEVER) !== [] || ($kind === 'file' && \in_array('svg', $parts, true))) {
				return ['ok' => false, 'error' => 'file_name "' . $name . '": this kind of file is never stored (PHP and other server scripts, web pages, server settings' . ($kind === 'file' ? ', SVG downloads' : '') . '), whatever HikaShop\'s allowed extensions say. Nothing was stored.'];
			}

			if ($kind === 'image' && $ext !== 'svg' && @getimagesizefromstring($content) === false) {
				return ['ok' => false, 'error' => 'kind image: the content is not an image. Nothing was stored.'];
			}

			$fileClass = $this->hkClass('file');
			$error     = null;
			$stored    = $fileClass->storeContent($content, $name, $kind === 'image' ? 'image' : 'file', null, null, $error);

			if ($stored === false) {
				$allowed = (string) hikashop_config()->get($kind === 'image' ? 'allowedimages' : 'allowedfiles');

				return ['ok' => false, 'error' => 'HikaShop refused the file (' . ($error ?: 'unknown') . '). Allowed extensions: ' . $allowed . '. Nothing was stored.'];
			}

			$row = (object) [
				'file_name'          => (string) $this->hkCleanValue('file', 'file_name', (string) ($arguments['title'] ?? $name)),
				'file_description'   => (string) $this->hkCleanValue('file', 'file_description', (string) ($arguments['description'] ?? '')),
				'file_path'          => $stored,
				'file_type'          => $kind === 'image' ? 'product' : 'file',
				'file_ref_id'        => $pid,
				'file_free_download' => !empty($arguments['free_download']) ? 1 : 0,
				'file_limit'         => (int) ($arguments['download_limit'] ?? 0),
				'file_ordering'      => 1 + (int) $this->db->setQuery("SELECT MAX(file_ordering) FROM #__hikashop_file WHERE file_ref_id = " . $pid . " AND file_type = " . $this->db->quote($kind === 'image' ? 'product' : 'file'))->loadResult(),
			];

			$id = $fileClass->save($row);

			if (!$id) {
				return ['ok' => false, 'error' => 'The file was stored as ' . $stored . ' but HikaShop refused to register it (a plugin stopped it). See hikashop_messages.'];
			}

			return ['ok' => true, 'file_id' => (int) $id, 'stored_as' => $stored, 'kind' => $kind, 'product_id' => $pid, 'bytes' => \strlen($content)];
		});
	}
}
