<?php
/**
 * @package     MCP for CS Kunena SEO
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Seo;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class CheckPageTool extends AbstractTool
{
	use KunenaSeoSupportTrait;

	public function getName(): string { return 'check_kunena_seo_page'; }

	public function getDescription(): string
	{
		return 'Fetch one Kunena page of this site as a guest (what a search engine gets) and report its canonical, meta, '
			. 'Open Graph and Twitter descriptions, share image and address, JSON-LD types and, on a topic, the '
			. 'DiscussionForumPosting in full, with a list of problems: no or several canonicals, a canonical that is not '
			. 'a full address, BBCode in a description, Kunena\'s e-mail banner as image, Kunena\'s own posting still in '
			. 'place, and Google\'s required fields (author.name, datePublished, text or image, a schema.org interaction '
			. 'type). Give exactly one of topic_id, category_id, forum_index: true, or path (an address on this site, '
			. 'to test a variant such as /forum/area/12-topic?start=0). Members-only pages answer 401/403 to a guest, '
			. 'which is correct.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'topic_id'    => ['type' => 'integer', 'description' => 'Kunena topic ID.'],
				'category_id' => ['type' => 'integer', 'description' => 'Kunena area (category) ID.'],
				'forum_index' => ['type' => 'boolean', 'description' => 'Check the forum index.'],
				'path'        => ['type' => 'string', 'description' => 'Address on this site, e.g. /forum/engage/97-my-topic?start=0.'],
				'kind'        => ['type' => 'string', 'enum' => ['topic', 'category', 'index'], 'description' => 'With path: what the page is, so the right checks run. Default: topic when the last part of the address starts with a topic ID ("412-my-topic") or it has id=, otherwise category.'],
				'include_posting' => ['type' => 'boolean', 'description' => 'Return the full DiscussionForumPosting (default true).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->ksRequireManage($actor);

		$this->refuseUnknownArguments($arguments);

		if ($error = $this->ksCheck()) {
			return $error;
		}

		foreach (['path', 'kind'] as $name) {
			if (isset($arguments[$name]) && !\is_string($arguments[$name])) {
				throw new \InvalidArgumentException($name . ' must be a string.');
			}
		}

		$given = array_filter([
			'topic_id'    => !empty($arguments['topic_id']),
			'category_id' => !empty($arguments['category_id']),
			'forum_index' => !empty($arguments['forum_index']),
			'path'        => trim((string) ($arguments['path'] ?? '')) !== '',
		]);

		if (\count($given) !== 1) {
			throw new \InvalidArgumentException('Give exactly one of topic_id, category_id, forum_index: true, or path.');
		}

		$root = $this->ksSiteRoot();

		if (!empty($arguments['topic_id'])) {
			$address = $this->ksTopicAddress((int) $arguments['topic_id']);

			if ($address === null) {
				return ToolResult::error('No Kunena topic with ID ' . (int) $arguments['topic_id'] . '.');
			}

			$url  = $root . '/' . $address;
			$kind = 'topic';
		} elseif (!empty($arguments['category_id'])) {
			$url  = $root . '/index.php?option=com_kunena&view=category&catid=' . (int) $arguments['category_id'];
			$kind = 'category';
		} elseif (!empty($arguments['forum_index'])) {
			// Through Kunena's home menu item: without an Itemid the non-SEF
			// address lands on /component/kunena/home, which no menu or link uses.
			$itemId = $this->ksKunenaItemId();

			$url  = $root . '/index.php?option=com_kunena&view=home' . ($itemId > 0 ? '&Itemid=' . $itemId : '');
			$kind = 'index';
		} else {
			$path = trim((string) $arguments['path']);
			$url  = preg_match('#^https?://#i', $path) ? $path : $root . '/' . ltrim($path, '/');
			$kind = (string) ($arguments['kind'] ?? '');

			if (!\in_array($kind, ['topic', 'category', 'index'], true)) {
				$route = (string) parse_url($url, PHP_URL_PATH);
				$kind  = preg_match('#/\d+-[^/]*$#', $route) || preg_match('#[?&]id=\d#', $url) ? 'topic' : 'category';
			}
		}

		$result = $this->ksInspect($this->ksFetch($url), $kind);

		// A page a guest can't open may still redirect to an address that names it
		// (Kunena redirects before it checks access): addresses only on a 200.
		if ($result['status'] !== 200) {
			unset($result['redirects'], $result['posting'], $result['meta'], $result['canonical'], $result['jsonld_types']);
			$result['url'] = isset($arguments['path']) ? $url : null;
		}

		if (isset($arguments['include_posting']) && !$arguments['include_posting']) {
			unset($result['posting']);
		}

		return ToolResult::json(['kind' => $kind] + $result);
	}
}
