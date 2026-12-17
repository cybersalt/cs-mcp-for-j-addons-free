<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\MassActions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** HikaShop → System → Mass actions → New / Edit → Save (class.massaction saveForm() rules, then save()). */
final class SaveMassActionTool extends AbstractTool
{
	use HikashopBootTrait;
	use MassActionsTrait;

	public function getName(): string { return 'save_hikashop_mass_action'; }

	public function getDescription(): string
	{
		return 'Create (no id) or change (id) a HikaShop mass action (HikaShop → System → Mass actions): name, description, published, '
			. 'the table it works on (product, order, user, category, address…; set on create only), button (show it as a button on that '
			. 'listing), once (handle each record only once), and its triggers, filters and actions, each a list of {"name", "data"} as '
			. 'get_hikashop_mass_action returns them. A list you give replaces that whole list; lists you leave out stay. Triggers include '
			. 'HikaShop 6.8\'s "mcp" (On MCP request: the mass action becomes a tool of HikaShop\'s own MCP server; data.args = '
			. '[{"name": argument, "filter": column}]), "http", "schedule", "cron" and the HikaShop events. Super Users only: a mass action '
			. 'can change any table, add users to any Joomla group and run SQL. HikaShop\'s internal tables (Joomla users, link tables) are '
			. 'refused, as in HikaShop\'s own form.';
	}

	public function getInputSchema(): array
	{
		$list = ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'data' => ['type' => 'object', 'additionalProperties' => true]], 'required' => ['name'], 'additionalProperties' => false]];

		return [
			'type'       => 'object',
			'properties' => [
				'id'          => ['type' => 'integer', 'description' => 'The massaction_id to change. Leave out to create one.'],
				'name'        => ['type' => 'string'],
				'description' => ['type' => 'string'],
				'published'   => ['type' => 'boolean'],
				'table'       => ['type' => 'string', 'description' => 'The data it works on (product, order, user, category, address, discount…). Create only.'],
				'button'      => ['type' => 'boolean', 'description' => 'Show it as a button on that table\'s HikaShop listing.'],
				'once'        => ['type' => 'boolean', 'description' => 'Handle each record only once (HikaShop keeps a list of the records it did).'],
				'triggers'    => $list + ['description' => 'Replaces the triggers.'],
				'filters'     => $list + ['description' => 'Replaces the filters.'],
				'actions'     => $list + ['description' => 'Replaces the actions.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		return $this->hkExec($actor, 'massaction', 'manage', function () use ($arguments, $actor): array {
			if ($err = $this->hkMassActionSuperUserGuard($actor, 'create or change')) {
				return ['ok' => false, 'error' => $err . ' Nothing was saved.'];
			}

			$class  = $this->hkClass('massaction');
			$id     = (int) ($arguments['id'] ?? 0);
			$before = $id > 0 ? $class->get($id) : null;

			if ($id > 0 && !$before) {
				return ['ok' => false, 'error' => 'No mass action ' . $id . '. Nothing was saved.'];
			}

			$el = new \stdClass();

			if ($id > 0) {
				$el->massaction_id = $id;
			}

			// As saveForm(): the plain columns through strip_tags (HikaShop prints the name in its listing buttons).
			foreach (['name', 'description'] as $k) {
				if (isset($arguments[$k])) {
					$el->{'massaction_' . $k} = $this->hkPlainText((string) $arguments[$k]);
				}
			}

			foreach (['published', 'button', 'once'] as $k) {
				if (isset($arguments[$k])) {
					$el->{'massaction_' . $k} = !empty($arguments[$k]) ? 1 : 0;
				}
			}

			// Only the tables HikaShop's own form offers (it skips the "internal" ones, e.g. #__users).
			$tables = array_filter(hikashop_get('helper.massaction-relation')->tables(), static fn ($t) => empty($t->internal));

			if ($before && $this->hkMassActionTableIsInternal((string) $before->massaction_table)) {
				return ['ok' => false, 'error' => 'Mass action ' . $id . ' works on an internal HikaShop table, which HikaShop\'s own form never offers. Nothing was saved.'];
			}

			if (isset($arguments['table'])) {
				$table = (string) $arguments['table'];

				if ($before && $table !== (string) $before->massaction_table) {
					return ['ok' => false, 'error' => 'table is set when a mass action is created (its filters and actions belong to that table). Make a new one instead. Nothing was saved.'];
				}

				if (!isset($tables[$table])) {
					return ['ok' => false, 'error' => 'table "' . $table . '" is not a HikaShop mass action table. Known: ' . implode(', ', array_keys($tables)) . '. Nothing was saved.'];
				}

				$el->massaction_table = $table;
			} elseif (!$before) {
				return ['ok' => false, 'error' => 'A new mass action needs table (one of ' . implode(', ', array_keys($tables)) . '). Nothing was saved.'];
			}

			try {
				foreach (['triggers', 'filters', 'actions'] as $part) {
					if (\array_key_exists($part, $arguments)) {
						$el->{'massaction_' . $part} = $this->hkMassActionList($arguments[$part], $part);
					}
				}
			} catch (\InvalidArgumentException $e) {
				return ['ok' => false, 'error' => $e->getMessage() . ' Nothing was saved.'];
			}

			if (!$before && !isset($el->massaction_name)) {
				return ['ok' => false, 'error' => 'A new mass action needs a name. Nothing was saved.'];
			}

			$new = $class->save($el);

			if (!$new) {
				return ['ok' => false, 'error' => 'HikaShop refused to save the mass action (see hikashop_messages). Nothing was saved.'];
			}

			$after = $class->get((int) $new);

			return [
				'ok'      => true,
				'created' => $before === null,
				'id'      => (int) $new,
				'item'    => [
					'massaction_id'   => (int) $after->massaction_id,
					'name'            => $after->massaction_name,
					'table'           => $after->massaction_table,
					'published'       => (int) $after->massaction_published,
					'button'          => (int) ($after->massaction_button ?? 0),
					'once'            => (int) ($after->massaction_once ?? 0),
				] + $this->hkMassActionOut($after),
			];
		}, true);
	}
}
