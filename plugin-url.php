// Cria a regra de URL amigável
add_action('init', function() {
    add_rewrite_rule('^crm-login/?$', 'wp-content/plugins/crm/login-crm.php', 'top');
});

// Atualiza as regras de link permanente ao ativar o plugin
register_activation_hook(__FILE__, 'flush_rewrite_rules');