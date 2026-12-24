<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class ListValueChoicesTool extends AcfToolBase
{
	public function getName(): string { return 'list_acf_value_choices'; }

	public function getDescription(): string
	{
		return 'Lists what an Advanced Custom Fields field can be filled with: the articles its filters let through, Convert Forms forms, files in the folder of a download button, countries or currencies. For the other types it says how a value looks.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema(['field_id' => ['type' => 'integer', 'description' => 'Id of the field (list_acf_fields).'],
			'search' => ['type' => 'string', 'description' => 'Part of the name.'],
			'limit'  => ['type' => 'integer', 'description' => '1 to 300, default 100.'],
		], ['field_id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$field  = $this->acfRequireValueField($actor, $arguments['field_id']);
		if (!$actor->authorise('core.manage', $field['component'])) {
			$this->acfRequireValueEdit($actor, $field);
		}
		$type   = (string) $field['type'];
		$search = isset($arguments['search']) ? mb_strtolower(trim($this->acfString($arguments['search'], 'search', 200))) : '';
		$limit  = $this->acfInt($arguments['limit'] ?? 100, 'limit', 1, 300);
		$p      = $field['fieldparams'];
		$all    = match (true) {
			$type === 'acfarticles' && ($p['articles_type'] ?? '') !== 'linked' => $this->acfArticleChoices($field, [], $search, $limit + 1),
			$type === 'acfconvertforms'   => $this->acfFormChoices($field),
			$type === 'acfcountry'        => $this->acfCountries(),
			$type === 'acfcurrency'       => $this->acfCurrencies(),
			$type === 'acfdownloadbutton' => array_combine($files = $this->acfFolderFiles($field), $files),
			default                       => null,
		};
		$base = ['field_id' => $field['id'], 'type' => $type, 'value' => self::$acfTypes[$type][1] ?? 'a text'];
		if ($all === null) {
			return ToolResult::json($base + ['choices' => 'free to fill in' . match ($type) {
				'acfchainedfields' => '; get_acf_chained_choices, in MCP for Advanced Custom Fields Pro, lists the choices of each level',
				'acfmodule'        => '; MCP4J\'s list_modules lists the modules',
				'acfupload'        => '; MCP4J\'s list_media lists the files on the site',
				default            => '',
			}]);
		}
		$choices = [];
		foreach ($all as $key => $name) {
			if ($search === '' || str_contains(mb_strtolower("$key $name"), $search)) {
				$choices[] = (string) $key === (string) $name ? $name : ['value' => $key, 'name' => $name];
			}
		}
		$more = count($choices) > $limit;

		return ToolResult::json(array_filter($base + [
			'shown'   => min($limit, count($choices)),
			'more'    => $more ? 'There are more. Narrow it down with search, or raise limit.' : null,
			'choices' => array_slice($choices, 0, $limit),
		], static fn ($v) => $v !== null));
	}

	/** Values belong to items: what counts is the right to the item and the field. */
	protected function acfGate(User $actor): void {}
}
