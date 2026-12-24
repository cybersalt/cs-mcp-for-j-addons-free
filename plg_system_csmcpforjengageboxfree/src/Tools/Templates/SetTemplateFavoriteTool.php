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

final class SetTemplateFavoriteTool extends EngageboxToolBase
{
	use TemplatesTrait;

	public function getName(): string { return 'set_engagebox_template_favorite'; }

	public function getDescription(): string
	{
		return 'Marks a template of EngageBox\'s library as a favourite, or takes the mark away. Favourites are shared by everyone who works with EngageBox on this site.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'template_id' => ['type' => 'integer', 'description' => 'Template id from list_engagebox_templates.'],
			'favorite'    => ['type' => 'boolean'],
		], ['template_id', 'favorite']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->ebRequire($actor, 'core.create');
		$id = $this->ebInt($arguments['template_id'], 'template_id', 1);
		$on = $this->ebBool($arguments['favorite'], 'favorite');
		$favorites = $this->tplFavorites();
		if ($on && !in_array($id, array_map(static fn ($t) => (int) ($t['id'] ?? 0), $this->tplList()['templates'] ?? []), true)) {
			$this->ebBad("There is no template $id in the list on this site. See list_engagebox_templates.");
		}
		unset($favorites[$id]);
		if ($on) {
			$favorites[$id] = true;
		}
		$this->tplWrite('favorites.json', $favorites === [] ? new \stdClass() : $favorites);

		return ToolResult::json(['ok' => isset($this->tplFavorites()[$id]) === $on, 'template_id' => $id, 'favorite' => $on]);
	}
}
