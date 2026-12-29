<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Extension;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\CMS\Event\PageCache\SetCachingEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Easy Custom Code (Web357): the tools for every feature of the free edition.
 * They work on both editions. The Pro features are in csmcpforjeasycustomcodepro, which
 * shares no tool name with this add-on.
 *
 * Read and tested with Easy Custom Code 1.0.0. Saving goes through its own library, which
 * compiles a code and writes its file; reading and switching off use the table, so that
 * they also work when that library is damaged. No tool runs a stored code.
 */
final class Csmcpforjeasycustomcodefree extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;

	protected $autoloadLanguage = true;

	private const TOOLS = [
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\GetInfoTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\CheckHealthTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\ListAssetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\GetAssetTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\CheckCodeTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\CreatePreviewTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\CreateAssetTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\UpdateAssetTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\SetStateTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\ReorderAssetsTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\RebuildFilesTool::class,
		\Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools\DeleteAssetsTool::class,
	];

	public static function getSubscribedEvents(): array
	{
		// Without MCP4J the event class does not exist; the site must keep working.
		if (!class_exists(RegisterToolsEvent::class)) {
			return [];
		}

		return [RegisterToolsEvent::EVENT_NAME => 'onRegisterTools', 'onPageCacheSetCaching' => 'keepPreviewsOut'];
	}

	/**
	 * A preview link works for ten minutes. Joomla's page cache would keep the page longer, so a
	 * request with such a link is neither stored in it nor answered from it. No setting changes.
	 */
	public function keepPreviewsOut(SetCachingEvent $event): void
	{
		$input = $this->getApplication()->getInput();
		// Any visitor can send a list here instead of text.
		if (is_string($input->get('ecc_preview', null, 'raw')) && preg_match('/^[a-f0-9]{32}\z/', $input->getCmd('ecc_preview', '')) === 1) {
			$event->addResult(false);
		}
	}

	public function onRegisterTools(RegisterToolsEvent $event): void
	{
		$registry = $event->getRegistry();
		$db       = $this->getDatabase();

		foreach (self::TOOLS as $toolClass) {
			$registry->register(new $toolClass($db));
		}
	}

	public static function getToolClasses(): array
	{
		return self::TOOLS;
	}
}
