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

final class ListTemplatesTool extends EngageboxToolBase
{
	use TemplatesTrait;

	public function getName(): string { return 'list_engagebox_templates'; }

	public function getDescription(): string
	{
		return 'Lists the ready-made popups of EngageBox\'s template library, from the list kept on this site: id, title, category, goal, and whether it needs Pro. If there is no list yet, fetch it with refresh_engagebox_templates.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'search'    => ['type' => 'string', 'description' => 'Part of the title.'],
			'category'  => ['type' => 'string', 'description' => 'One of the categories the answer lists.'],
			'goal'      => ['type' => 'string', 'description' => 'One of the goals the answer lists.'],
			'only'      => ['type' => 'string', 'enum' => ['free', 'pro', 'favorites']],
			'limit'     => ['type' => 'integer', 'description' => '1 to 200, default 50.'],
			'offset'    => ['type' => 'integer', 'description' => 'Skip this many, to page through.'],
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$search   = isset($arguments['search']) ? mb_strtolower($this->ebString($arguments['search'], 'search', 200)) : '';
		$category = isset($arguments['category']) ? mb_strtolower($this->ebString($arguments['category'], 'category', 200)) : '';
		$goal     = isset($arguments['goal']) ? mb_strtolower($this->ebString($arguments['goal'], 'goal', 200)) : '';
		$only     = isset($arguments['only']) ? $this->ebEnum($arguments['only'], 'only', ['free', 'pro', 'favorites']) : '';
		$limit    = $this->ebInt($arguments['limit'] ?? 50, 'limit', 1, 200);
		$offset   = $this->ebInt($arguments['offset'] ?? 0, 'offset');
		$list     = $this->tplList();
		if ($list === null) {
			return ToolResult::json(['templates' => [], 'note' => 'This site has no list of templates yet. refresh_engagebox_templates fetches it from templates.tassos.gr.']);
		}
		$favorites = $this->tplFavorites();
		$all       = array_map(fn ($t) => $this->tplOut($t, $favorites), $list['templates']);
		$found     = array_values(array_filter($all, static fn ($t) => ($search === '' || str_contains(mb_strtolower($t['title']), $search))
			&& ($category === '' || in_array($category, array_map('mb_strtolower', $t['categories']), true))
			&& ($goal === '' || in_array($goal, array_map('mb_strtolower', $t['goals']), true))
			&& ($only !== 'free' || !$t['needs_pro']) && ($only !== 'pro' || $t['needs_pro']) && ($only !== 'favorites' || $t['favorite'])));
		$facet = static fn (string $key): array => array_values(array_unique(array_merge([], ...array_column($all, $key))));

		return ToolResult::json([
			'fetched'    => $list['fetched'],
			'total'      => count($found),
			'templates'  => array_slice($found, $offset, $limit),
			'categories' => $facet('categories'),
			'goals'      => $facet('goals'),
		]);
	}
}
