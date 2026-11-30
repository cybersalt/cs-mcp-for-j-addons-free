<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

/** What CwmtemplatesController::templateExport() / templateImport() move between sites. */
trait TemplateTransferTrait
{
	/**
	 * Template param naming a template code file => that code's type
	 * (CwmtemplatecodeTable::LAYOUT_DIRECTORIES). Proclaim's export leaves
	 * the module layout (7) out; its import reads it. Both are carried here.
	 */
	private const CODE_PARAMS = [
		'sermonstemplate'        => 1,
		'sermontemplate'         => 2,
		'teacherstemplate'       => 3,
		'teachertemplate'        => 4,
		'seriesdisplaystemplate' => 5,
		'seriesdisplaytemplate'  => 6,
		'moduletemplate'         => 7,
	];

	private const FORMAT = 'proclaim-template-export';

	/** Export (core.edit) and import (core.create) both ask the template code section (userCanWriteTemplateCode()). */
	protected function requireTemplateCodeAction(\Joomla\CMS\User\User $actor, string $action, string $what): void
	{
		if (!$actor->authorise($action, 'com_proclaim.templatecode')) {
			throw new \RuntimeException('Permission denied: ' . $what . ' needs ' . ($action === 'core.edit' ? 'Edit' : 'Create')
				. ' on Proclaim\'s template code permissions, as in Proclaim (it carries template code, which is PHP).');
		}
	}
}
