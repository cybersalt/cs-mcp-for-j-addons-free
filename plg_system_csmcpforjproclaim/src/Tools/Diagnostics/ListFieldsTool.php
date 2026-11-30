<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimTypes;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * The fields of a Proclaim edit form, read from the form Proclaim's own model
 * loads, so the create_/update_ tools and this list can't drift apart.
 */
final class ListFieldsTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'list_proclaim_fields'; }

	public function getDescription(): string
	{
		return 'List the fields of one Proclaim edit form (message, media file, teacher, series, ...): name, type, label, '
			. 'whether it is required, its default and, for lists, the allowed values. Use the names in the fields object of '
			. 'the create_proclaim_* and update_proclaim_* tools (params.* fields go in fields.params).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'type'     => ['type' => 'string', 'enum' => array_keys(ProclaimTypes::TYPES), 'description' => 'Record type.'],
				'fieldset' => ['type' => 'string', 'description' => 'Only this fieldset (tab), optional.'],
			],
			'required'             => ['type'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$t     = ProclaimTypes::get((string) ($arguments['type'] ?? ''));
		$model = $this->pcModel($t['model']);
		$form  = $model->getForm([], false);

		if (!$form instanceof Form) {
			throw new \RuntimeException('Proclaim\'s ' . $t['label'] . ' form could not be loaded.');
		}

		$never  = array_merge(['id', 'asset_id', 'checked_out', 'checked_out_time', 'modified_by', 'modified'], $t['drop']);
		$only   = trim((string) ($arguments['fieldset'] ?? ''));
		$out    = [];

		foreach ($this->pcFormFields($form) as [$name, $fieldsetName, $field]) {
			if (($only !== '' && $fieldsetName !== $only) || \in_array($name, $never, true)) {
				continue;
			}

			$entry = [
				'name'     => $name,
				'type'     => strtolower((string) $field->type),
				'label'    => trim(strip_tags(Text::_((string) $field->getAttribute('label', '')))),
				'fieldset' => $fieldsetName,
			];

			if ($field->required) {
				$entry['required'] = true;
			}

			$default = $field->getAttribute('default');

			if ($default !== null && $default !== '') {
				$entry['default'] = $default;
			}

			if ($this->pcIsSecretKey((string) $field->fieldname)) {
				$entry['secret'] = true;
			}

			$options = $this->options($form, $field);

			if ($options !== []) {
				$entry['options'] = $options;
			}

			$out[] = $entry;
		}

		return ToolResult::json(['type' => $t['type'], 'label' => $t['label'], 'count' => \count($out), 'fields' => $out]);
	}

	/** Static <option> values only; database-driven lists would be one query per field. */
	private function options(Form $form, object $field): array
	{
		// FormField::$element is protected; the form hands out the same XML.
		$group = (string) $field->group;
		$xml   = $form->getFieldXml((string) $field->fieldname, $group !== '' ? $group : null);

		if (!$xml instanceof \SimpleXMLElement) {
			return [];
		}

		$out = [];

		foreach ($xml->option as $option) {
			$out[] = ['value' => (string) $option['value'], 'text' => trim(strip_tags(Text::_(trim((string) $option))))];

			if (\count($out) >= 50) {
				break;
			}
		}

		return $out;
	}
}
