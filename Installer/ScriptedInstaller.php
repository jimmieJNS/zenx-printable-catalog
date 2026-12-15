<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        zen_deregister_admin_pages(['toolsJnsPrintableCatalog']);
        zen_register_admin_page(
            'toolsJnsPrintableCatalog',
            'BOX_TOOLS_JNS_PRINTABLE_CATALOG',
            'FILENAME_JNS_PRINTABLE_CATALOG',
            '',
            'tools',
            'Y',
            502
        );
        global $db;
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsJnsPrintableCatalog')");
        parent::executeInstall();
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['toolsJnsPrintableCatalog']);
        parent::executeUninstall();
    }
}
