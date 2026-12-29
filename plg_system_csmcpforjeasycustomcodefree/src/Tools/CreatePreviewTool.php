<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

use Joomla\CMS\Uri\Uri;

final class CreatePreviewTool extends EasycustomcodeToolBase
{
	protected const ADDS_ONLY = true;

	public function getName(): string { return 'create_easycustomcode_preview'; }

	public function getDescription(): string
	{
		return 'Make a link that shows a page of the site with a code that is not switched on or not saved yet, next to the codes that run now. Name a stored asset (id), send a code of your own, or both to try a change of that asset. Visitors see nothing of it. Whoever has the link gets the code in the browser for 10 minutes, also when Joomla\'s page cache is on, so share it only with people who may see it. Links clicked on that page keep the preview. The code is in a file in the site\'s cache folder; it goes when the asset is changed, or after the 10 minutes with the next call of these tools. Refuses menu items without a page of their own or that visitors cannot open, and says so when a visitor would get the login page or the offline page.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'id'           => ['type' => 'integer', 'minimum' => 1, 'description' => 'A stored asset. It is shown as if it were switched on.'],
			'type'         => ['type' => 'string', 'enum' => array_keys(self::POSITIONS), 'description' => 'Needed without id.'],
			'position'     => ['type' => 'string', 'enum' => ['head', 'footer', 'after_body', 'before_body']],
		] + $this->ecCodeProperties() + [
			'menu_item_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The page to open. Left out: the home page.'],
		]);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$rows = $this->ecRows();
		$old  = isset($arguments['id']) ? $this->ecRow($rows, $this->ecId($arguments)) : null;
		$type = $this->ecChoice($arguments, 'type', array_keys(self::POSITIONS)) ?? $old['type'] ?? throw $this->ecBad('Name an asset with id, or send type and code.');
		$code = $this->ecCodeArgument($arguments, $type);
		if ($code === null && ($old === null || $old['type'] !== $type)) {
			throw $this->ecBad((str_starts_with($type, 'url_') ? 'urls' : 'code') . ' is missing.');
		}
		$place = $this->ecChoice($arguments, 'position', self::POSITIONS[$type]) ?? ($old !== null && $old['type'] === $type ? $old['position'] : self::POSITIONS[$type][0]);
		$row   = array_replace($old ?? ['id' => -1, 'title' => 'preview', 'rules' => ''], ['type' => $type, 'position' => $place, 'code' => $code ?? $old['code'], 'published' => 1]);
		$this->ecRequireRaw($row);
		$menu = $this->ecInt($arguments, 'menu_item_id', 1, 4294967295);
		if ($menu !== null) {
			$item = $this->ecMenuRow($menu);
			if ($item === null || !$this->ecMenuLive($item)) {
				throw $this->ecBad('There is no published menu item ' . $menu . ' on the site.');
			}
			$to = $this->ecMenuTarget($item);
			if ($to === null || $to['type'] !== 'component') {
				throw $this->ecBad('Menu item ' . $menu . ' is of type ' . $item['type'] . ($item['type'] !== 'alias' ? ' and' : ($to === null ? ', leads nowhere and' : ', leads to menu item ' . $to['id'] . ' of type ' . $to['type'] . ' and')) . ' has no page of its own, so it cannot show the code. Name a menu item that opens a page.');
			}
			if (($why = $this->ecMenuClosed($to)) !== null) {
				throw $this->ecBad('Visitors cannot open the page of menu item ' . $to['id'] . ($to['id'] === $item['id'] ? '' : ', where menu item ' . $menu . ' leads') . ': ' . $why . '. Name a menu item that opens a page.');
			}
			$item = $to;
			$menu = (int) $to['id'];
		} else {
			[$parts, $default] = $this->ecSiteLanguages();
			$item               = $this->ecHome($parts === [] ? '' : $default);
		}
		if (($why = $this->ecSilent()) !== null) {
			throw $this->ecBad($why . ', so a preview would show nothing.');
		}
		$row              = $this->ecPrepare($row);
		$rows[$row['id']] = $row;
		$shown            = isset($this->ecRunning($rows)[$row['id']]);
		$draft            = [];
		foreach ($rows as $one) {
			// Only what this page needs: the codes that run now and the one to try, without titles and the text as typed.
			if ($one['published'] !== 1) {
				continue;
			}
			$file    = in_array($one['type'], ['css', 'js'], true);
			$draft[] = ['id' => max(0, $one['id']), 'type' => $one['type'], 'position' => $one['position'], 'code' => $file ? '' : $one['code'], 'compiled' => $file ? $one['compiled'] : '', 'rules' => $one['rules'], 'published' => 1]
				+ ($one['id'] === $row['id'] ? ['tried' => 1] : []);
		}
		$token = \Web357\EasyCustomCode\Services::drafts()->create($draft);
		$out   = [
			'url'       => Uri::root() . '?' . ($menu === null ? '' : 'Itemid=' . $menu . '&') . 'ecc_preview=' . $token . '&ecc_t=' . time(),
			'valid_for' => '10 minutes',
			'shows'     => ucfirst($this->ecName($row)) . ', ' . $this->ecPlace($row) . ', ' . $this->ecReach($row) . '.',
			'saved'     => 'Nothing was saved, and visitors see no change. The codes of this preview are in a file in the cache folder of the site; it goes when the asset is changed, or after the 10 minutes with the next call of these tools.',
		];
		$notes = $this->ecBarriers($item);
		if ($row['id'] > 0 && $this->ecFile($row) === 'changed') {
			$notes[] = 'The page gets the text in the file of this asset, and ' . $this->ecFileWrong($row) . '. rebuild_easycustomcode_files writes it again.';
		}
		if (!$shown) {
			$notes[] = 'This code will not show: ' . ($this->ecPayload($row) === '' ? 'nothing comes out of it.' : 'on the free edition only the first published code of each type and position runs.');
		}
		if ($notes !== []) {
			$out['notes'] = $notes;
		}
		if (($findings = $this->ecFindings($row)) !== []) {
			$out['look_at'] = $findings;
		}

		return ToolResult::json($out);
	}
}
