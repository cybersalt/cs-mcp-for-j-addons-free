<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class CreateFromTemplateTool extends EngageboxToolBase
{
	use TemplatesTrait;

	public function getName(): string { return 'create_engagebox_popup_from_template'; }

	public function getDescription(): string
	{
		return 'Creates an EngageBox popup from a ready-made template (ids from list_engagebox_templates). It is fetched from templates.tassos.gr with the download key set in Tassos\' framework plugin, and saved as a new, unpublished popup. '
			. 'Pro templates need EngageBox Pro and a valid key. Needs an account whose text filters allow raw HTML, as templates bring their own CSS.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'template_id' => ['type' => 'integer', 'description' => 'Template id.'],
			'name'        => ['type' => 'string', 'description' => 'Name of the popup, at most 50 characters. Default: the template\'s title.'],
		], ['template_id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.create');
		$id    = $this->ebInt($arguments['template_id'], 'template_id', 1);
		$name  = array_key_exists('name', $arguments) ? $this->ebTitle($arguments['name'], 'name') : null;
		if ($name === '') {
			$this->ebBad('name cannot be empty.');
		}
		$this->ebRequireRaw('A template');
		$known = null;
		foreach ($this->tplList()['templates'] ?? [] as $t) {
			$known = (int) ($t['id'] ?? 0) === $id ? $this->tplOut($t, []) : $known;
		}
		if ($known === null) {
			$this->ebBad("There is no template $id in the list on this site. See list_engagebox_templates, or fetch a new list with refresh_engagebox_templates.");
		}
		if ($known['needs_pro'] && !$this->ebIsPro()) {
			$this->ebBad("Template $id " . $this->ebShow($known['title']) . ' needs EngageBox Pro, and this site runs the free edition.');
		}
		$key  = trim((string) (json_decode((string) ($this->ebExtensionRow('plugin', 'nrframework', 'system')['params'] ?? ''), true)['key'] ?? ''));
		$url  = str_replace(['{{PROJECT}}', '{{TEMPLATE}}', '{{DOWNLOAD_KEY}}'], ['engagebox', (string) $id, rawurlencode($key)], (string) \constant('TF_TEMPLATE_GET_URL'));
		$data = $this->tplFetch($url, $key);
		if (!empty($data['error'])) {
			$why = is_string($data['response'] ?? null) ? $this->tplClean($data['response'], $key) : '';

			return ToolResult::error('The template server did not give template ' . $id . ($why !== '' ? '. It said: ' . $this->ebShow($why) : '') . '. The download key of Tassos\' framework plugin is ' . ($key === '' ? 'not set.' : 'set.'));
		}
		$item = $data['response']['template'] ?? null;
		if (!is_array($item)) {
			return ToolResult::error('The template server answered without a popup.');
		}
		$item['name'] = $name ?? mb_substr(trim(strip_tags($known['title'])) ?: "Template $id", 0, 50);
		$row = $this->ebImportRow($item + ['boxtype' => 'custom'], "Template $id", 'no', true);
		$row['params'] += $this->ebNewRow()['params'];
		$row = $this->ebSave($arguments, $row);

		return ToolResult::json(['ok' => true, 'template' => $known, 'popup' => $this->ebSummary($row, 0)] + $this->ebAdvice($row));
	}
}
