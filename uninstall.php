<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('garuda_redirect_rules');
