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
 * HikaShop → System → Import → "Import from text" (controllers/import.php import(),
 * textarea: helper.import handleContent()), with the same options.
 *
 * HikaShop's import stores every value as given (no tag stripping, no Joomla text
 * filters), unlike its product form. So, like Joomla's own rule for unfiltered
 * HTML, only Super Users may run it here; everyone else creates products with
 * create_hikashop_product, which cleans each column as HikaShop's form does.
 */
final class ImportCsvTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'import_hikashop_csv'; }

	public function getDescription(): string
	{
		return 'Import products from CSV text with HikaShop\'s own importer (System → Import → from text): the same columns as HikaShop\'s '
			. 'product export (product_code is the key; categories, price_value, images, files, characteristics and variants as HikaShop '
			. 'writes them; the separator is detected from the header). Options as in HikaShop: update_existing (change products whose '
			. 'product_code exists), create_categories, force_publish, update_quantity, keep_other_variants. images / files take file '
			. 'names already in HikaShop\'s upload folders; http(s) addresses are downloaded only with download_remote_files: true. '
			. 'HikaShop\'s importer stores values unfiltered, so this needs a Super User. Returns HikaShop\'s import report.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'csv'                   => ['type' => 'string', 'description' => 'The CSV, header line first (at most 5 MB).'],
				'update_existing'       => ['type' => 'boolean', 'description' => 'Change products whose product_code already exists (default: skip them).'],
				'create_categories'     => ['type' => 'boolean', 'description' => 'Create categories that do not exist yet.'],
				'force_publish'         => ['type' => 'boolean', 'description' => 'Publish every imported product (default true, as HikaShop).'],
				'update_quantity'       => ['type' => 'boolean', 'description' => 'Add product_quantity to the stock instead of replacing it.'],
				'keep_other_variants'   => ['type' => 'boolean', 'description' => 'Keep variants of updated products that the CSV does not list (default true).'],
				'download_remote_files' => ['type' => 'boolean', 'description' => 'Download http(s) images / files into HikaShop\'s folders (default false).'],
				'template_product_id'   => ['type' => 'integer', 'description' => 'Business edition: copy missing values from this product, as HikaShop\'s template option.'],
			],
			'required'             => ['csv'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$csv = (string) ($arguments['csv'] ?? '');

		if (trim($csv) === '' || \strlen($csv) > 5242880) {
			throw new \InvalidArgumentException('csv: give the CSV text, header line first, at most 5 MB.');
		}

		return $this->hkExec($actor, 'import', 'manage', function () use ($csv, $arguments, $actor): array {
			if (!$actor->authorise('core.admin')) {
				return ['ok' => false, 'error' => 'HikaShop\'s importer stores every value unfiltered (HTML and all), so MCP for HikaShop lets only Super Users run it. Use create_hikashop_product / update_hikashop_product instead. Nothing was imported.'];
			}

			$remote = !empty($arguments['download_remote_files']);

			// images / files: a file name in HikaShop's folders, or (when allowed) an http(s) address. Never a path.
			if ($err = $this->checkFileColumns($csv, $remote)) {
				return ['ok' => false, 'error' => $err . ' Nothing was imported.'];
			}

			$import = hikashop_get('helper.import');

			if (!empty($arguments['template_product_id'])) {
				if (!$this->hkLevel(2)) {
					return ['ok' => false, 'error' => 'template_product_id is a HikaShop Business option. Nothing was imported.'];
				}

				$import->addTemplate((int) $arguments['template_product_id']);
			}

			$import->overwrite               = !empty($arguments['update_existing']);
			$import->createCategories        = !empty($arguments['create_categories']);
			$import->force_published         = !\array_key_exists('force_publish', $arguments) || !empty($arguments['force_publish']);
			$import->update_product_quantity = !empty($arguments['update_quantity']);
			$import->keep_other_variants     = !\array_key_exists('keep_other_variants', $arguments) || !empty($arguments['keep_other_variants']);
			$import->store_images_locally    = $remote;
			$import->store_files_locally     = $remote;

			ob_start();

			try {
				$ok = $import->handleContent($csv);
			} finally {
				ob_end_clean();
			}

			return [
				'ok'        => (bool) $ok,
				'lines'     => (int) $import->totalTry,
				'valid'     => (int) $import->totalValid,
				'inserted'  => (int) $import->totalInserted,
				'skipped'   => (int) $import->totalSkipped,
				'updated'   => max(0, (int) $import->totalValid - (int) $import->totalInserted - (int) $import->totalSkipped),
				'columns'   => array_values(array_filter((array) $import->columns, static fn ($c) => \is_string($c))),
			];
		});
	}

	/**
	 * Look at the images / files columns before HikaShop does. Returns an error text or null.
	 * The text is read as real CSV (quoted cells may hold new lines) with every separator HikaShop's
	 * importer may pick, so a different reading cannot hide a path from this check.
	 */
	private function checkFileColumns(string $csv, bool $remote): ?string
	{
		foreach ([',', ';', "\t", '|'] as $sep) {
			$fh = fopen('php://temp', 'r+');
			fwrite($fh, $csv);
			rewind($fh);

			try {
				$want = null;
				$n    = 0;

				while (($row = fgetcsv($fh, 0, $sep, '"', '\\')) !== false) {
					$n++;

					if ($row === [null]) {
						continue;
					}

					if ($want === null) {
						$want = [];

						foreach ($row as $i => $c) {
							if (\in_array(strtolower(trim((string) $c, " \"'")), ['images', 'files', 'images_path', 'files_path'], true)) {
								$want[$i] = strtolower(trim((string) $c, " \"'"));
							}
						}

						if ($want === []) {
							break;
						}

						continue;
					}

					foreach ($want as $i => $c) {
						foreach (preg_split('/[;|,]/', (string) ($row[$i] ?? '')) ?: [] as $v) {
							if ($err = $this->checkFileValue(trim($v), $c, $n, $remote)) {
								return $err;
							}
						}
					}
				}
			} finally {
				fclose($fh);
			}
		}

		return null;
	}

	private function checkFileValue(string $v, string $col, int $line, bool $remote): ?string
	{
		if ($v === '') {
			return null;
		}

		if (preg_match('#^https?://#i', $v)) {
			return $remote ? null : 'Record ' . $line . ', ' . $col . ': "' . $v . '" is an address; set download_remote_files: true to let HikaShop download it.';
		}

		if ($v !== basename(str_replace('\\', '/', $v)) || str_starts_with($v, '.') || str_contains($v, ':') || preg_match('/[[:cntrl:]]/', $v)) {
			return 'Record ' . $line . ', ' . $col . ': "' . $v . '" must be a file name in HikaShop\'s upload folder (no path).';
		}

		return null;
	}
}
