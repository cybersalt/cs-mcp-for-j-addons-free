<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools\Values;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacffree\Tools\AcfToolBase;
use Joomla\CMS\User\User;

final class PreviewFieldTool extends AcfToolBase
{
	public function getName(): string { return 'preview_acf_field'; }

	public function getDescription(): string
	{
		return 'Shows the HTML that a field of Advanced Custom Fields makes on one article, contact, user or category, as its own plugin builds it. Without the template around it, and without asking the publishing rules. PHP fields are not run.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->acfSchema(['field_id' => ['type' => 'integer', 'description' => 'Id of the field (list_acf_fields).'],'item_id' => ['type' => 'integer', 'description' => 'Id of the article, contact, user or category the field is on.'],'include_personal' => ['type' => 'boolean', 'description' => 'true to see email addresses, phone numbers and addresses of users and contacts. Default false.'],], ['field_id', 'item_id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$field = $this->acfRequireValueField($actor, $arguments['field_id']);
		$type  = (string) $field['type'];
		$item  = $this->acfRequireItem($actor, (string) $field['context'], $arguments['item_id'], false);
		if ($type === 'acfphp') {
			$this->acfBad('A PHP field runs its code when it is shown; it is not run here. Open the page to see it (fetch_rendered_url).');
		}
		if ($type === 'acfmodule') {
			$this->acfBad('A module only shows on a page of the site itself; get_acf_values names the module, fetch_rendered_url gets the page.');
		}
		if ($this->acfIsPersonal($type, (string) $field['context']) && !(isset($arguments['include_personal']) && $this->acfBool($arguments['include_personal'], 'include_personal'))) {
			$this->acfBad('This field holds personal data. Ask with include_personal: true to see it.');
		}
		if (($this->acfAllTypes()[$type] ?? null) !== true) {
			$this->acfBad("The plugin of the field type $type is switched off or not installed, so the field shows nothing.");
		}
		if (($why = $this->acfWhyNotOnItem($field, $item)) !== '') {
			$this->acfBad("The field does not show on this $item[kind]: $why.");
		}
		try {
			$html = $this->acfRender($field, $item);
		} catch (McpException $e) {
			throw $e;
		} catch (\Throwable) {
			return ToolResult::error('This field cannot be shown outside a page of the site. fetch_rendered_url gets the page itself.');
		}
		$rules = $this->acfIsPro() && $this->acfRuleList($field['params']['rules'] ?? []) !== [];

		return ToolResult::json(array_filter([
			'field_id' => $field['id'],
			'item'     => $item['title'],
			'html'     => mb_substr($html, 0, 20000),
			'cut_off'  => mb_strlen($html) > 20000 ? 'The HTML has ' . mb_strlen($html) . ' characters; the first 20000 are here.' : null,
			'note'     => $html !== '' ? ($rules ? 'The field has publishing rules, so not every visitor sees this.' : null)
				: ($type === 'acfarticles' ? 'Fields with articles only show on the site itself; fetch_rendered_url gets the page.' : 'Nothing: the field has no value here, or it only shows on the site itself.'),
		], static fn ($v) => $v !== null));
	}

	/** Values belong to items: what counts is the right to the item and the field. */
	protected function acfGate(User $actor): void {}
}
