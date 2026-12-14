<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change a HikaShop category through class.category save() (keeps HikaShop's nested-set tree right). */
final class SaveCategoryTool extends AbstractTool
{
	use HikashopBootTrait;

	private const READONLY = ['category_left', 'category_right', 'category_depth', 'category_created', 'category_modified', 'category_id'];

	public function getName(): string { return 'save_hikashop_category'; }

	public function getDescription(): string
	{
		return 'Create (no id) or change (id) a HikaShop category through HikaShop\'s own save, which keeps its category tree in order and runs its plugins. '
			. 'data: category_name, category_parent_id (moves it; the type follows the new parent), category_type for a top-level one '
			. '(product, manufacturer, tax), category_description (HTML), category_published, category_alias, category_page_title, '
			. 'category_meta_description, category_keywords, category_access, category_layout, custom-field columns. Only the columns given change.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'   => ['type' => 'integer'],
				'data' => ['type' => 'object', 'additionalProperties' => true],
			],
			'required' => ['data'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'category', 'manage', function () use ($arguments): array {
			$db    = $this->db;
			$data  = (array) ($arguments['data'] ?? []);
			$id    = (int) ($arguments['id'] ?? 0);
			$cols  = $this->hkColumns('category');
			$isNew = $id <= 0;

			if ($data === []) {
				return ['ok' => false, 'error' => 'data is empty. Nothing was saved.'];
			}

			if (!$isNew && !$db->setQuery('SELECT COUNT(*) FROM #__hikashop_category WHERE category_id = ' . $id)->loadResult()) {
				return ['ok' => false, 'error' => 'No category ' . $id . '. Nothing was saved.'];
			}

			if ($isNew && trim((string) ($data['category_name'] ?? '')) === '') {
				return ['ok' => false, 'error' => 'data.category_name is required for a new category. Nothing was saved.'];
			}

			$obj = new \stdClass();

			foreach ($data as $col => $val) {
				if (!isset($cols[$col])) {
					return ['ok' => false, 'error' => '"' . $col . '" is not a column of #__hikashop_category. Nothing was saved.'];
				}

				if (\in_array($col, self::READONLY, true)) {
					return ['ok' => false, 'error' => $col . ' is kept by HikaShop itself. Nothing was saved.'];
				}

				if ($col === 'category_namekey' && !$isNew) {
					return ['ok' => false, 'error' => 'category_namekey cannot be changed (tax rules and settings refer to it). Nothing was saved.'];
				}

				try {
					$obj->$col = \is_array($val) || \is_object($val) ? $this->hkCleanList('category', (string) $col, (array) $val) : $this->hkCleanValue('category', (string) $col, $val);
				} catch (\InvalidArgumentException $ex) {
					return ['ok' => false, 'error' => $ex->getMessage() . ' Nothing was saved.'];
				}
			}

			if (isset($obj->category_parent_id)) {
				$parent = $db->setQuery('SELECT category_id, category_type FROM #__hikashop_category WHERE category_id = ' . (int) $obj->category_parent_id)->loadAssoc();

				if (!$parent) {
					return ['ok' => false, 'error' => 'category_parent_id ' . (int) $obj->category_parent_id . ' does not exist. Nothing was saved.'];
				}
			}

			if ($isNew) {
				if (empty($obj->category_parent_id)) {
					$type = (string) ($obj->category_type ?? 'product');
					$top  = (int) $db->setQuery('SELECT category_id FROM #__hikashop_category WHERE category_namekey = ' . $db->quote($type) . ' AND category_parent_id = (SELECT category_id FROM #__hikashop_category WHERE category_type = \'root\' LIMIT 1)')->loadResult();

					if ($top) {
						$obj->category_parent_id = $top;
					}
				}
			} else {
				$obj->category_id = $id;
			}

			$class  = $this->hkClass('category');
			$status = $class->save($obj);

			if (!$status) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the category (a move under itself or its own branch is not allowed). See hikashop_messages.'];
			}

			return ['ok' => true, 'created' => $isNew, 'category' => $db->setQuery('SELECT * FROM #__hikashop_category WHERE category_id = ' . (int) $status)->loadAssoc()];
		});
	}
}
