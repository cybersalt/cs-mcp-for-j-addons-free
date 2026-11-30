<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use CWM\Component\Proclaim\Administrator\Helper\Cwmparams;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * "Sermons on Romans 8": the reference is read by Proclaim's own parser and
 * the list comes from Proclaim's SITE sermons model (CwmsermonsModel), with
 * its filter.book + minChapt/maxChapt chapter range. So the answer is what the
 * front end's Sermons list shows this user: their view levels, published (and
 * optionally archived) messages, series and publish-window rules, the site
 * language, and the default template's list restrictions.
 *
 * The site model is built for a menu request, so its state is set here the way
 * its populateState() would (template params merged with the admin params).
 */
final class SearchMessagesByScriptureTool extends AbstractTool
{
	use ProclaimBootTrait;
	use MessageSupportTrait;

	public function getName(): string { return 'search_proclaim_messages_by_scripture'; }

	public function getDescription(): string
	{
		return 'Find Proclaim messages (sermons, studies) on a Bible passage, the way the site\'s Sermons list filters by '
			. 'book: "Romans" (any chapter), "Rom 8" or "Romans 8-9" (references inside those chapters). The reference is '
			. 'parsed by Proclaim\'s own scripture parser (names and abbreviations in the site languages). Returns what a site '
			. 'visitor with your access levels sees: published messages (plus archived with include_archived), newest '
			. 'first, paged, each with teachers, scriptures, series and site URL. Call get_proclaim_message for one in full.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'reference'        => ['type' => 'string', 'description' => 'A book, or book and chapters: "John", "Rom 8", "Psalms 23-24", "1 Corinthians 13".'],
				'include_archived' => ['type' => 'boolean', 'description' => 'Also archived messages (Proclaim\'s "show archived: both"). Default false.'],
				'limit'            => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
				'offset'           => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
			],
			'required'             => ['reference'],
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

		[$book, $from, $to, $label] = $this->msgParseScripture($this->requireString($arguments, 'reference'));

		$limit  = $this->pcLimit($arguments);
		$offset = $this->pcOffset($arguments);

		// CwmsermonsModel::populateState(): template params, then the admin params.
		$template = Cwmparams::getTemplateparams();
		$params   = $template->params instanceof Registry ? clone $template->params : new Registry($template->params ?? '');
		$params->merge(Cwmparams::getAdmin()->params);

		$model = $this->getModel('com_proclaim', 'Cwmsermons', 'Site');
		$model->setState('params', $params);
		$model->setState('template', $template);
		$model->setState('filter.book', $book);
		$model->setState('filter.show_archived', !empty($arguments['include_archived']) ? '2' : '0');
		$model->setState('list.fullordering', 'study.studydate DESC');
		$model->setState('list.limit', $limit);
		$model->setState('list.start', $offset);

		// addBookChapterWhere() reads the chapter range from the request.
		$input = $this->app()->getInput();
		$old   = [$input->get('minChapt'), $input->get('maxChapt')];
		$input->set('minChapt', (int) $from);
		$input->set('maxChapt', (int) $to);

		try {
			$items = $model->getItems();
			$total = (int) $model->getTotal();
		} finally {
			$input->set('minChapt', $old[0]);
			$input->set('maxChapt', $old[1]);
		}

		$out = [];

		foreach ($items as $item) {
			$id      = (int) $item->id;
			$refs    = array_map(fn (object $r): string => $this->msgScriptureShape($r)['reference'], (array) ($item->scriptures ?? []));
			$teach   = array_map(static fn (object $t): string => (string) ($t->teachername ?? ''), (array) ($item->teachers ?? []));
			$intro   = trim(html_entity_decode(strip_tags((string) ($item->studyintro ?? '')), ENT_QUOTES, 'UTF-8'));

			$out[] = [
				'id'          => $id,
				'title'       => (string) $item->studytitle,
				'date'        => (string) $item->studydate,
				'teachers'    => array_values(array_filter($teach)),
				'scriptures'  => $refs,
				'series'      => $item->series_text ?? null,
				'intro'       => mb_strlen($intro) > 400 ? mb_substr($intro, 0, 400) . '…' : $intro,
				'state'       => $this->pcStateName((int) $item->published),
				'media_files' => $item->mids !== null && $item->mids !== '' ? \count(explode(',', (string) $item->mids)) : 0,
				'hits'        => (int) $item->hits,
				'url'         => $this->pcSiteUrl('cwmsermon', $id),
			];
		}

		return ToolResult::json([
			'reference' => $label,
			'matched'   => ['booknumber' => $book, 'chapter_from' => $from, 'chapter_to' => $to],
			'total'     => $total,
			'offset'    => $offset,
			'limit'     => $limit,
			'has_more'  => $offset + \count($out) < $total,
			'items'     => $out,
		]);
	}
}
