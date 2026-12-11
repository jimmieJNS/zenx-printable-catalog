<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        // This builder replaces Printable Price List: remove its (dead on
        // staging, plugin not ported) Configuration menu pages. The PL_*
        // configuration rows/groups are left dormant for rollback/reference;
        // no PrintablePriceList files are installed by this plugin.
        zen_deregister_admin_pages([
            'configPrintablePricelist',
            'configPricelistProfile1',
            'configPricelistProfile2',
            'configPricelistProfile3',
            'toolsJnsPrintableCatalog',
        ]);
        zen_register_admin_page(
            'toolsJnsPrintableCatalog',
            'BOX_TOOLS_JNS_PRINTABLE_CATALOG',
            'FILENAME_JNS_PRINTABLE_CATALOG',
            '',
            'tools',
            'Y',
            502
        );
        parent::executeInstall();
    }

    protected function executeUninstall()
    {
        // Catalog builder only; Printable Price List menu pages are not
        // restored automatically (re-register them if that plugin returns).
        zen_deregister_admin_pages(['toolsJnsPrintableCatalog']);
        parent::executeUninstall();
    }
}
