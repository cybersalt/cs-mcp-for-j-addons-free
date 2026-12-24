<?php
/**
 * @package     MCP for EngageBox
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\Popups;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjengageboxfree\Tools\EngageboxToolBase;
use Joomla\CMS\User\User;

final class GetButtonCodeTool extends EngageboxToolBase
{
	public function getName(): string { return 'get_engagebox_button_code'; }

	public function getDescription(): string
	{
		return 'Gives the HTML of a button or link that opens, closes or toggles an EngageBox popup, as the editor button does. Put it in an article, a module or another popup; the tool itself changes nothing.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->ebSchema([
			'id'     => ['type' => 'integer', 'description' => 'Popup id.'],
			'text'   => ['type' => 'string', 'description' => 'Text on the button. Default "Open".'],
			'action' => ['type' => 'string', 'enum' => ['open', 'close', 'toggle'], 'description' => 'Default open.'],
			'tag'    => ['type' => 'string', 'enum' => ['button', 'link'], 'description' => 'Default button.'],
			'url'    => ['type' => 'string', 'description' => 'For a link: where it goes in a browser without JavaScript.'],
			'css_class' => ['type' => 'string', 'description' => 'CSS classes, such as "btn btn-primary".'],
		], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row    = $this->ebRow($this->ebInt($arguments['id'], 'id', 1));
		$text   = $this->ebPlain($arguments['text'] ?? 'Open', 'text', 200) ?: 'Open';
		$action = $this->ebEnum($arguments['action'] ?? 'open', 'action', ['open', 'close', 'toggle']);
		$tag    = $this->ebEnum($arguments['tag'] ?? 'button', 'tag', ['button', 'link']);
		$class  = trim($this->ebString($arguments['css_class'] ?? '', 'css_class', 200));
		if (!preg_match('/^[A-Za-z0-9_ :\/-]*$/', $class)) {
			$this->ebBad('css_class takes CSS class names; got ' . $this->ebShow($class) . '.');
		}
		if (isset($arguments['url']) && $tag !== 'link') {
			$this->ebBad('url is for tag link.');
		}
		$url   = isset($arguments['url']) ? $this->ebUrl($arguments['url'], 'url') : '#';
		$safe  = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
		$attrs = ($class !== '' ? ' class="' . $safe($class) . '"' : '') . ' data-ebox="' . (int) $row['id'] . '"' . ($action === 'toggle' ? '' : ' data-ebox-cmd="' . $action . '"');
		$notes = [];
		if ((int) $row['published'] !== 1) {
			$notes[] = 'The popup is ' . (self::$ebStates[(int) $row['published']] ?? 'not published') . '; the button does nothing until it is published.';
		}
		if (($row['params']['display_conditions_type'] ?? '') !== '') {
			$notes[] = 'The popup has display conditions: the button works only on pages where they let it show.';
		}
		if ((string) $row['triggermethod'] !== 'ondemand') {
			$notes[] = 'The popup also opens by itself. With trigger on_demand it opens by the button only.';
		}

		return ToolResult::json(array_filter([
			'html'   => $tag === 'button' ? "<button type=\"button\"$attrs>" . $safe($text) . '</button>' : '<a href="' . $safe($url) . "\"$attrs>" . $safe($text) . '</a>',
			'popup'  => ['id' => (int) $row['id'], 'name' => $this->ebTyped($row['name'])],
			'notes'  => $notes,
		], static fn ($v) => $v !== []));
	}
}
