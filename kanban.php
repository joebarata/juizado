// DEBUG MODE
define('KANBAN_DEBUG', true);
if (KANBAN_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    
    if (isset($_POST['kanban_action'])) {
        error_log('KANBAN AJAX: ' . $_POST['kanban_action']);
        error_log('POST DATA: ' . print_r($_POST, true));
    }
}

<?php
if (!defined('ABSPATH')) exit;

global $wpdb;

// Nomenclatura consistente
$table_columns = 'kanban_columns';
$table_cards   = 'kanban_cards';
$table_notes   = 'kanban_notes';
$table_history = 'kanban_history';

// AJAX handler deve vir ANTES de qualquer HTML
if (isset($_POST['kanban_action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => '', 'data' => null];
    
    try {
        switch ($_POST['kanban_action']) {
            case 'move_card':
                $card_id = intval($_POST['card_id']);
                $old_column = $wpdb->get_var($wpdb->prepare(
                    "SELECT column_id FROM $table_cards WHERE id = %d", $card_id
                ));
                
                $result = $wpdb->update($table_cards, 
                    [
                        'column_id' => intval($_POST['column_id']), 
                        'position' => intval($_POST['position']),
                        'updated_at' => current_time('mysql')
                    ], 
                    ['id' => $card_id]
                );
                
                if ($result !== false) {
                    // Registrar histórico
                    $wpdb->insert($table_history, [
                        'card_id' => $card_id,
                        'action' => 'move',
                        'old_column' => $old_column,
                        'new_column' => intval($_POST['column_id']),
                        'user' => wp_get_current_user()->display_name,
                        'created_at' => current_time('mysql')
                    ]);
                    
                    $response['success'] = true;
                    $response['message'] = 'Card movido com sucesso!';
                }
                break;
                
            case 'add_card':
                // Preparar dados
                $whatsapp = isset($_POST['whatsapp']) ? preg_replace('/[^0-9]/', '', $_POST['whatsapp']) : '';
                $phone = isset($_POST['phone']) ? preg_replace('/[^0-9]/', '', $_POST['phone']) : '';
                $expiration_date = !empty($_POST['expiration_date']) ? date('Y-m-d', strtotime(str_replace('/', '-', $_POST['expiration_date']))) : null;
                
                $data = [
                    'column_id'       => intval($_POST['column_id']),
                    'client_name'     => sanitize_text_field($_POST['client_name']),
                    'email'           => isset($_POST['email']) ? sanitize_email($_POST['email']) : '',
                    'whatsapp'        => $whatsapp,
                    'phone'           => $phone,
                    'document'        => isset($_POST['document']) ? sanitize_text_field($_POST['document']) : '',
                    'demand'          => isset($_POST['demand']) ? sanitize_textarea_field($_POST['demand']) : '',
                    'case_type'       => isset($_POST['case_type']) ? sanitize_text_field($_POST['case_type']) : '',
                    'priority'        => isset($_POST['priority']) ? sanitize_text_field($_POST['priority']) : 'media',
                    'responsible'     => isset($_POST['responsible']) ? sanitize_text_field($_POST['responsible']) : wp_get_current_user()->display_name,
                    'estimated_value' => isset($_POST['estimated_value']) ? floatval(str_replace(['R$', '.', ','], ['', '', '.'], $_POST['estimated_value'])) : 0,
                    'expiration_date' => $expiration_date,
                    'position'        => 0,
                    'created_at'      => current_time('mysql'),
                    'updated_at'      => current_time('mysql')
                ];
                
                // Verificar se a coluna existe
                $column_exists = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM $table_columns WHERE id = %d", 
                    $data['column_id']
                ));
                
                if (!$column_exists) {
                    $response['message'] = 'Coluna não existe!';
                    break;
                }
                
                $result = $wpdb->insert($table_cards, $data);
                
                if ($result !== false) {
                    $new_id = $wpdb->insert_id;
                    
                    // Registrar histórico
                    $wpdb->insert($table_history, [
                        'card_id' => $new_id,
                        'action' => 'create',
                        'new_column' => $data['column_id'],
                        'user' => wp_get_current_user()->display_name,
                        'created_at' => current_time('mysql')
                    ]);
                    
                    $response['success'] = true;
                    $response['message'] = 'Lead criado com sucesso!';
                    $response['data'] = ['card_id' => $new_id];
                    
                    // Retornar também os dados do card criado para atualizar a interface
                    $new_card = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM $table_cards WHERE id = %d", $new_id
                    ), ARRAY_A);
                    
                    if ($new_card) {
                        $response['data']['card'] = $new_card;
                    }
                } else {
                    $response['message'] = 'Erro ao inserir no banco de dados: ' . $wpdb->last_error;
                }
                break;

            case 'edit_card':
                $whatsapp = isset($_POST['whatsapp']) ? preg_replace('/[^0-9]/', '', $_POST['whatsapp']) : '';
                $phone = isset($_POST['phone']) ? preg_replace('/[^0-9]/', '', $_POST['phone']) : '';
                $expiration_date = !empty($_POST['expiration_date']) ? date('Y-m-d', strtotime(str_replace('/', '-', $_POST['expiration_date']))) : null;
                
                $data = [
                    'client_name'     => sanitize_text_field($_POST['client_name']),
                    'email'           => isset($_POST['email']) ? sanitize_email($_POST['email']) : '',
                    'whatsapp'        => $whatsapp,
                    'phone'           => $phone,
                    'document'        => isset($_POST['document']) ? sanitize_text_field($_POST['document']) : '',
                    'demand'          => isset($_POST['demand']) ? sanitize_textarea_field($_POST['demand']) : '',
                    'case_type'       => isset($_POST['case_type']) ? sanitize_text_field($_POST['case_type']) : '',
                    'priority'        => isset($_POST['priority']) ? sanitize_text_field($_POST['priority']) : 'media',
                    'responsible'     => isset($_POST['responsible']) ? sanitize_text_field($_POST['responsible']) : wp_get_current_user()->display_name,
                    'estimated_value' => isset($_POST['estimated_value']) ? floatval(str_replace(['R$', '.', ','], ['', '', '.'], $_POST['estimated_value'])) : 0,
                    'expiration_date' => $expiration_date,
                    'updated_at'      => current_time('mysql')
                ];
                
                $result = $wpdb->update($table_cards, $data, ['id' => intval($_POST['card_id'])]);
                
                if ($result !== false) {
                    $response['success'] = true;
                    $response['message'] = 'Lead atualizado com sucesso!';
                }
                break;

            case 'delete_card':
                $card_id = intval($_POST['card_id']);
                
                // Verificar se o card existe
                $card_exists = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM $table_cards WHERE id = %d", $card_id
                ));
                
                if (!$card_exists) {
                    $response['message'] = 'Card não encontrado!';
                    break;
                }
                
                // Registrar histórico antes de deletar
                $wpdb->insert($table_history, [
                    'card_id' => $card_id,
                    'action' => 'delete',
                    'user' => wp_get_current_user()->display_name,
                    'created_at' => current_time('mysql')
                ]);
                
                // Deletar card
                $result1 = $wpdb->delete($table_cards, ['id' => $card_id]);
                $result2 = $wpdb->delete($table_notes, ['card_id' => $card_id]);
                
                if ($result1 !== false) {
                    $response['success'] = true;
                    $response['message'] = 'Lead excluído com sucesso!';
                }
                break;

            case 'add_note':
                $data = [
                    'card_id' => intval($_POST['card_id']),
                    'note'    => isset($_POST['note']) ? sanitize_textarea_field($_POST['note']) : '',
                    'author'  => wp_get_current_user()->display_name,
                    'type'    => isset($_POST['note_type']) ? sanitize_text_field($_POST['note_type']) : 'observacao',
                    'created_at' => current_time('mysql')
                ];
                
                $result = $wpdb->insert($table_notes, $data);
                
                if ($result !== false) {
                    $response['success'] = true;
                    $response['message'] = 'Anotação salva com sucesso!';
                    $response['data'] = ['note_id' => $wpdb->insert_id];
                }
                break;
                
            case 'get_card_details':
                $card_id = intval($_POST['card_id']);
                $card = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM $table_cards WHERE id = %d", $card_id
                ), ARRAY_A);
                
                if ($card) {
                    $notes = $wpdb->get_results($wpdb->prepare(
                        "SELECT * FROM $table_notes WHERE card_id = %d ORDER BY created_at DESC", $card_id
                    ), ARRAY_A);
                    
                    $history = $wpdb->get_results($wpdb->prepare(
                        "SELECT * FROM $table_history WHERE card_id = %d ORDER BY created_at DESC LIMIT 10", $card_id
                    ), ARRAY_A);
                    
                    $response['success'] = true;
                    $response['data'] = [
                        'card' => $card,
                        'notes' => $notes,
                        'history' => $history
                    ];
                } else {
                    $response['message'] = 'Card não encontrado!';
                }
                break;
                
            case 'update_card_priority':
                $result = $wpdb->update($table_cards, 
                    ['priority' => sanitize_text_field($_POST['priority'])], 
                    ['id' => intval($_POST['card_id'])]
                );
                
                if ($result !== false) {
                    $response['success'] = true;
                    $response['message'] = 'Prioridade atualizada!';
                }
                break;
                
            case 'get_column_cards':
                $column_id = intval($_POST['column_id']);
                $cards = $wpdb->get_results($wpdb->prepare(
                    "SELECT kc.*, 
                     (SELECT note FROM $table_notes WHERE card_id = kc.id ORDER BY created_at DESC LIMIT 1) as last_note,
                     (SELECT COUNT(*) FROM $table_notes WHERE card_id = kc.id) as notes_count
                     FROM $table_cards kc 
                     WHERE kc.column_id = %d 
                     ORDER BY 
                        CASE priority 
                            WHEN 'urgente' THEN 1 
                            WHEN 'alta' THEN 2 
                            WHEN 'media' THEN 3 
                            WHEN 'baixa' THEN 4 
                            ELSE 5 
                        END,
                     kc.position ASC", 
                    $column_id
                ), ARRAY_A);
                
                $response['success'] = true;
                $response['data'] = $cards;
                break;
        }
    } catch (Exception $e) {
        $response['message'] = 'Erro: ' . $e->getMessage();
    }
    
    echo json_encode($response);
    wp_die(); // Importante para WordPress
}

// Função para criar tabelas se não existirem
function setup_kanban_tables() {
    global $wpdb, $table_columns, $table_cards, $table_notes, $table_history;
    
    $charset_collate = $wpdb->get_charset_collate();
    
    // Tabela de colunas
    $sql_columns = "CREATE TABLE IF NOT EXISTS {$table_columns} (
        id INT(11) NOT NULL AUTO_INCREMENT,
        title VARCHAR(100) NOT NULL,
        color VARCHAR(20) DEFAULT '#3b82f6',
        max_cards INT(11) DEFAULT 0,
        position INT(11) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) {$charset_collate};";
    
    // Tabela de cards
    $sql_cards = "CREATE TABLE IF NOT EXISTS {$table_cards} (
        id INT(11) NOT NULL AUTO_INCREMENT,
        column_id INT(11) NOT NULL,
        client_name VARCHAR(200) NOT NULL,
        email VARCHAR(200),
        whatsapp VARCHAR(20),
        phone VARCHAR(20),
        document VARCHAR(50),
        demand TEXT,
        case_type VARCHAR(100),
        priority ENUM('baixa', 'media', 'alta', 'urgente') DEFAULT 'media',
        responsible VARCHAR(100),
        estimated_value DECIMAL(10,2),
        expiration_date DATE,
        position INT(11) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        INDEX idx_column (column_id),
        INDEX idx_priority (priority),
        INDEX idx_responsible (responsible),
        INDEX idx_expiration (expiration_date)
    ) {$charset_collate};";
    
    // Tabela de anotações
    $sql_notes = "CREATE TABLE IF NOT EXISTS {$table_notes} (
        id INT(11) NOT NULL AUTO_INCREMENT,
        card_id INT(11) NOT NULL,
        note TEXT NOT NULL,
        author VARCHAR(100),
        type ENUM('observacao', 'decisao', 'contato', 'documento') DEFAULT 'observacao',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        INDEX idx_card (card_id)
    ) {$charset_collate};";
    
    // Tabela de histórico
    $sql_history = "CREATE TABLE IF NOT EXISTS {$table_history} (
        id INT(11) NOT NULL AUTO_INCREMENT,
        card_id INT(11) NOT NULL,
        action VARCHAR(50) NOT NULL,
        old_column INT(11),
        new_column INT(11),
        details TEXT,
        user VARCHAR(100),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        INDEX idx_card (card_id),
        INDEX idx_action (action)
    ) {$charset_collate};";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_columns);
    dbDelta($sql_cards);
    dbDelta($sql_notes);
    dbDelta($sql_history);
    
    // Inserir colunas padrão se a tabela estiver vazia
    $columns_count = $wpdb->get_var("SELECT COUNT(*) FROM {$table_columns}");
    if ($columns_count == 0) {
        $default_columns = [
            ['title' => 'Novos Leads', 'color' => '#3b82f6', 'position' => 1],
            ['title' => 'Contato Inicial', 'color' => '#f59e0b', 'position' => 2],
            ['title' => 'Análise Jurídica', 'color' => '#8b5cf6', 'position' => 3],
            ['title' => 'Proposta Enviada', 'color' => '#10b981', 'position' => 4],
            ['title' => 'Convertido', 'color' => '#7c3aed', 'position' => 5]
        ];
        
        foreach ($default_columns as $col) {
            $wpdb->insert($table_columns, $col);
        }
    }
}

// Executar setup
setup_kanban_tables();

// Carregar dados APÓS o AJAX handler
$columns = $wpdb->get_results("SELECT * FROM $table_columns ORDER BY position", ARRAY_A);
$cards_db = $wpdb->get_results("
    SELECT kc.*, 
           (SELECT note FROM $table_notes WHERE card_id = kc.id ORDER BY created_at DESC LIMIT 1) as last_note,
           (SELECT COUNT(*) FROM $table_notes WHERE card_id = kc.id) as notes_count
    FROM $table_cards kc 
    ORDER BY 
        CASE priority 
            WHEN 'urgente' THEN 1 
            WHEN 'alta' THEN 2 
            WHEN 'media' THEN 3 
            WHEN 'baixa' THEN 4 
            ELSE 5 
        END,
        kc.position ASC
", ARRAY_A);

// DEBUG: Verificar dados
// error_log('Total de colunas: ' . count($columns));
// error_log('Total de cards: ' . count($cards_db));

$stats = $wpdb->get_row("
    SELECT 
        COUNT(*) as total_leads,
        SUM(CASE WHEN priority = 'urgente' THEN 1 ELSE 0 END) as urgentes,
        SUM(CASE WHEN expiration_date <= CURDATE() THEN 1 ELSE 0 END) as expirados,
        SUM(estimated_value) as valor_total
    FROM $table_cards
", ARRAY_A);

$cards_por_coluna = [];
foreach ($cards_db as $c) { 
    if (!isset($cards_por_coluna[$c['column_id']])) {
        $cards_por_coluna[$c['column_id']] = [];
    }
    $cards_por_coluna[$c['column_id']][] = $c; 
}

// Tipos de caso
$case_types = [
    'Trabalhista' => '#e11d48',
    'Cível' => '#3b82f6',
    'Família' => '#8b5cf6',
    'Consumidor' => '#10b981',
    'Empresarial' => '#f59e0b',
    'Tributário' => '#6366f1',
    'Imobiliário' => '#84cc16',
    'Criminal' => '#64748b',
    'Previdenciário' => '#06b6d4',
    'Digital' => '#8b5cf6'
];
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kanban Jurídico - Fluxo de Captação</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@1/css/pico.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/pt.js"></script>
    <style>
        :root {
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --bg-card: #334155;
            --accent-primary: #7c3aed;
            --accent-secondary: #3b82f6;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --border-color: #475569;
            --urgent: #ef4444;
            --high: #f97316;
            --medium: #eab308;
            --low: #22c55e;
        }
        
        body { 
            background: var(--bg-primary); 
            color: var(--text-primary);
            font-family: 'Segoe UI', system-ui, sans-serif;
            margin: 0;
            padding: 0;
        }
        
        #wpcontent { 
            padding-left: 0 !important; 
            margin-left: 0 !important;
        }
        
        .crm-wrapper {
            padding: 20px;
            min-height: 100vh;
            background: var(--bg-primary);
        }
        
        /* Header */
        .crm-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: var(--bg-secondary);
            border-radius: 12px;
            border: 1px solid var(--border-color);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: var(--bg-secondary);
            padding: 15px;
            border-radius: 10px;
            border-left: 4px solid var(--accent-primary);
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: var(--accent-primary);
        }
        
        /* Kanban Grid */
        .kanban-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
            align-items: start;
        }
        
        .kanban-column {
            background: var(--bg-secondary);
            border-radius: 12px;
            border: 1px solid var(--border-color);
            min-height: 600px;
            display: flex;
            flex-direction: column;
        }
        
        .column-header {
            padding: 15px;
            border-radius: 12px 12px 0 0;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: white;
        }
        
        .column-counter {
            background: rgba(255,255,255,0.2);
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 12px;
        }
        
        .cards-container {
            padding: 15px;
            flex-grow: 1;
            min-height: 500px;
            transition: all 0.3s ease;
        }
        
        /* Cards */
        .kanban-card {
            background: var(--bg-card);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 12px;
            border: 1px solid var(--border-color);
            cursor: grab;
            position: relative;
            transition: all 0.2s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .kanban-card:hover {
            border-color: var(--accent-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(124, 58, 237, 0.2);
        }
        
        .card-priority {
            position: absolute;
            top: 10px;
            right: 10px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
        }
        
        .priority-urgente { background: var(--urgent); }
        .priority-alta { background: var(--high); }
        .priority-media { background: var(--medium); }
        .priority-baixa { background: var(--low); }
        
        .card-client {
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 5px;
            color: var(--text-primary);
        }
        
        .card-meta {
            display: flex;
            gap: 8px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }
        
        .card-tag {
            font-size: 11px;
            padding: 2px 6px;
            border-radius: 4px;
            background: rgba(124, 58, 237, 0.1);
            color: var(--accent-primary);
        }
        
        .card-actions {
            position: absolute;
            bottom: 10px;
            right: 10px;
            display: flex;
            gap: 5px;
            opacity: 0;
            transition: opacity 0.2s;
        }
        
        .kanban-card:hover .card-actions {
            opacity: 1;
        }
        
        .action-btn {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: rgba(0,0,0,0.5);
            border: none;
            color: white;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            transition: all 0.2s;
        }
        
        .action-btn:hover {
            background: var(--accent-primary);
            transform: scale(1.1);
        }
        
        /* Modal */
        .crm-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 10000;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(5px);
        }
        
        .modal-content {
            background: var(--bg-secondary);
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            border: 1px solid var(--border-color);
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        /* Responsividade */
        @media (max-width: 768px) {
            .kanban-grid {
                grid-template-columns: 1fr;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
        
        /* Animações */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .kanban-card {
            animation: fadeIn 0.3s ease-out;
        }
        
        /* Botões */
        .btn-primary {
            background: var(--accent-primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
        }
        
        .btn-primary:hover {
            background: #6d28d9;
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: var(--bg-card);
            color: var(--text-primary);
            border: 1px solid var(--border-color);
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .btn-secondary:hover {
            background: var(--border-color);
        }
        
        /* Formulários */
        input, select, textarea {
            background: var(--bg-card) !important;
            color: var(--text-primary) !important;
            border: 1px solid var(--border-color) !important;
            border-radius: 8px !important;
            padding: 10px !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }
        
        input:focus, select:focus, textarea:focus {
            border-color: var(--accent-primary) !important;
            outline: none !important;
            box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.1) !important;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: var(--text-secondary);
        }
        
        /* Debug */
        .debug-info {
            position: fixed;
            bottom: 10px;
            right: 10px;
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 10px;
            border-radius: 5px;
            font-size: 12px;
            z-index: 1000;
            display: none; /* Remova esta linha para ver debug */
        }
    </style>
</head>
<body>
    <div class="debug-info" id="debugInfo"></div>
    
    <div class="crm-wrapper">
        <!-- Header -->
        <div class="crm-header">
            <div>
                <h1 style="margin: 0; color: var(--accent-primary);">
                    <i class="fas fa-balance-scale"></i> Kanban Jurídico
                </h1>
                <p style="margin: 5px 0 0 0; color: var(--text-secondary);">
                    Sistema de Gestão de Captação e Andamento Processual
                </p>
            </div>
            <button class="btn-primary" onclick="openCardModal()">
                <i class="fas fa-plus"></i> Novo Lead
            </button>
        </div>
        
        <!-- Estatísticas -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_leads'] ?? 0; ?></div>
                <div class="stat-label">Total de Leads</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" style="color: var(--urgent);"><?php echo $stats['urgentes'] ?? 0; ?></div>
                <div class="stat-label">Casos Urgentes</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" style="color: var(--high);"><?php echo $stats['expirados'] ?? 0; ?></div>
                <div class="stat-label">Prazos Próximos</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">R$ <?php echo number_format($stats['valor_total'] ?? 0, 2, ',', '.'); ?></div>
                <div class="stat-label">Valor em Captação</div>
            </div>
        </div>
        
        <!-- Kanban Board -->
        <div class="kanban-grid" id="kanbanBoard">
            <?php foreach ($columns as $col): ?>
            <div class="kanban-column" data-column-id="<?= $col['id'] ?>">
                <div class="column-header" style="background: <?= $col['color'] ?>;">
                    <div>
                        <?= esc_html($col['title']) ?>
                        <div class="column-counter" id="counter-<?= $col['id'] ?>">
                            <?= count($cards_por_coluna[$col['id']] ?? []) ?>
                        </div>
                    </div>
                    <button class="action-btn" onclick="openCardModal(<?= $col['id'] ?>)">
                        <i class="fas fa-plus"></i>
                    </button>
                </div>
                <div class="cards-container" data-col="<?= $col['id'] ?>" id="container-<?= $col['id'] ?>">
                    <?php if (isset($cards_por_coluna[$col['id']])): ?>
                        <?php foreach ($cards_por_coluna[$col['id']] as $card): ?>
                        <div class="kanban-card" 
                             data-id="<?= $card['id'] ?>"
                             data-priority="<?= $card['priority'] ?>"
                             onclick="viewCardDetails(<?= $card['id'] ?>)">
                            <div class="card-priority priority-<?= $card['priority'] ?>"></div>
                            <div class="card-client"><?= esc_html($card['client_name']) ?></div>
                            <div class="card-meta">
                                <?php if ($card['case_type']): ?>
                                <span class="card-tag"><?= esc_html($card['case_type']) ?></span>
                                <?php endif; ?>
                                <?php if ($card['document']): ?>
                                <span class="card-tag">CPF/CNPJ: <?= esc_html($card['document']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div style="font-size: 12px; color: var(--text-secondary); margin-bottom: 10px;">
                                <?= wp_trim_words(esc_html($card['demand']), 15) ?>
                            </div>
                            <?php if ($card['last_note']): ?>
                            <div style="font-size: 11px; padding: 8px; background: rgba(0,0,0,0.2); border-radius: 4px; margin-top: 8px;">
                                <i class="fas fa-sticky-note"></i> <?= esc_html($card['last_note']) ?>
                            </div>
                            <?php endif; ?>
                            <div class="card-actions">
                                <button class="action-btn" onclick="event.stopPropagation(); editCard(<?= $card['id'] ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="action-btn" onclick="event.stopPropagation(); addNoteModal(<?= $card['id'] ?>)">
                                    <i class="fas fa-comment"></i>
                                </button>
                                <button class="action-btn" onclick="event.stopPropagation(); contactClient('<?= $card['whatsapp'] ?>')">
                                    <i class="fab fa-whatsapp"></i>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 20px; color: var(--text-secondary);">
                            <i class="fas fa-inbox" style="font-size: 24px; margin-bottom: 10px;"></i>
                            <p>Nenhum lead nesta etapa</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <!-- Modal Card -->
    <div id="cardModal" class="crm-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 style="margin: 0;" id="modalTitle">Novo Lead</h3>
                <button class="action-btn" onclick="closeModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <form id="cardForm">
                    <input type="hidden" id="cardId">
                    <input type="hidden" id="columnId">
                    
                    <div class="form-grid">
                        <div>
                            <label for="clientName">Nome do Cliente *</label>
                            <input type="text" id="clientName" required>
                        </div>
                        <div>
                            <label for="document">CPF/CNPJ</label>
                            <input type="text" id="document">
                        </div>
                    </div>
                    
                    <div class="form-grid">
                        <div>
                            <label for="whatsapp">WhatsApp *</label>
                            <input type="text" id="whatsapp" required placeholder="11999999999">
                        </div>
                        <div>
                            <label for="phone">Telefone</label>
                            <input type="text" id="phone">
                        </div>
                    </div>
                    
                    <div>
                        <label for="email">E-mail</label>
                        <input type="email" id="email">
                    </div>
                    
                    <div class="form-grid">
                        <div>
                            <label for="caseType">Tipo de Caso</label>
                            <select id="caseType">
                                <option value="">Selecione...</option>
                                <?php foreach ($case_types as $type => $color): ?>
                                <option value="<?= $type ?>"><?= $type ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="priority">Prioridade</label>
                            <select id="priority">
                                <option value="baixa">Baixa</option>
                                <option value="media" selected>Média</option>
                                <option value="alta">Alta</option>
                                <option value="urgente">Urgente</option>
                            </select>
                        </div>
                    </div>
                    
                    <div>
                        <label for="demand">Demanda *</label>
                        <textarea id="demand" rows="4" required></textarea>
                    </div>
                    
                    <div class="form-grid">
                        <div>
                            <label for="responsible">Responsável</label>
                            <input type="text" id="responsible" value="<?= wp_get_current_user()->display_name ?>">
                        </div>
                        <div>
                            <label for="estimatedValue">Valor Estimado</label>
                            <input type="number" id="estimatedValue" step="0.01">
                        </div>
                    </div>
                    
                    <div>
                        <label for="expirationDate">Prazo/Data Importante</label>
                        <input type="text" id="expirationDate" class="datepicker">
                    </div>
                    
                    <div style="display: flex; gap: 10px; margin-top: 20px;">
                        <button type="button" class="btn-primary" onclick="saveCard()" style="flex: 1;">
                            <span id="saveButtonText">Salvar Lead</span>
                        </button>
                        <button type="button" class="btn-secondary" onclick="closeModal()" style="flex: 1;">
                            Cancelar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal Detalhes -->
    <div id="detailsModal" class="crm-modal">
        <div class="modal-content" style="max-width: 800px;">
            <div class="modal-header">
                <h3 style="margin: 0;">Detalhes do Lead</h3>
                <button class="action-btn" onclick="closeDetailsModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="detailsContent">
                <!-- Carregado via AJAX -->
            </div>
        </div>
    </div>
    
    <!-- Modal Anotação -->
    <div id="noteModal" class="crm-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 style="margin: 0;">Nova Anotação</h3>
                <button class="action-btn" onclick="closeNoteModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="noteCardId">
                <div>
                    <label for="noteType">Tipo</label>
                    <select id="noteType">
                        <option value="observacao">Observação</option>
                        <option value="contato">Contato Realizado</option>
                        <option value="decisao">Decisão Tomada</option>
                        <option value="documento">Documento Enviado</option>
                    </select>
                </div>
                <div>
                    <label for="noteContent">Anotação *</label>
                    <textarea id="noteContent" rows="5" required></textarea>
                </div>
                <div style="margin-top: 20px;">
                    <button class="btn-primary" onclick="saveNote()" style="width: 100%;">
                        Salvar Anotação
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Kanban iniciado');
        
        // Inicializar Sortable
        const containers = document.querySelectorAll('.cards-container');
        containers.forEach(container => {
            new Sortable(container, {
                group: 'kanban',
                animation: 150,
                ghostClass: 'dragging',
                onEnd: function(evt) {
                    const cardId = evt.item.getAttribute('data-id');
                    const columnId = evt.to.getAttribute('data-col');
                    const position = evt.newIndex;
                    
                    moveCard(cardId, columnId, position);
                }
            });
        });
        
        // Inicializar datepicker
        flatpickr('.datepicker', {
            locale: 'pt',
            dateFormat: 'd/m/Y',
            altInput: true,
            altFormat: 'd/m/Y',
            minDate: 'today'
        });
        
        // Máscaras para telefone
        const whatsappInput = document.getElementById('whatsapp');
        const phoneInput = document.getElementById('phone');
        
        if (whatsappInput) {
            whatsappInput.addEventListener('input', function(e) {
                this.value = this.value.replace(/\D/g, '');
            });
        }
        
        if (phoneInput) {
            phoneInput.addEventListener('input', function(e) {
                this.value = this.value.replace(/\D/g, '');
            });
        }
        
        // Atualizar contadores
        updateColumnCounts();
    });
    
    function openCardModal(columnId = null) {
        console.log('Abrindo modal para coluna:', columnId);
        const modal = document.getElementById('cardModal');
        const title = document.getElementById('modalTitle');
        const saveBtn = document.getElementById('saveButtonText');
        
        document.getElementById('cardId').value = '';
        document.getElementById('columnId').value = columnId || '';
        document.getElementById('clientName').value = '';
        document.getElementById('whatsapp').value = '';
        document.getElementById('phone').value = '';
        document.getElementById('email').value = '';
        document.getElementById('document').value = '';
        document.getElementById('demand').value = '';
        document.getElementById('caseType').value = '';
        document.getElementById('priority').value = 'media';
        document.getElementById('responsible').value = '<?= wp_get_current_user()->display_name ?>';
        document.getElementById('estimatedValue').value = '';
        document.getElementById('expirationDate').value = '';
        
        title.textContent = 'Novo Lead';
        saveBtn.textContent = 'Salvar Lead';
        
        modal.style.display = 'flex';
    }
    
    function editCard(cardId) {
        console.log('Editando card:', cardId);
        const formData = new FormData();
        formData.append('kanban_action', 'get_card_details');
        formData.append('card_id', cardId);
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            console.log('Dados do card:', data);
            if (data.success) {
                const card = data.data.card;
                const modal = document.getElementById('cardModal');
                const title = document.getElementById('modalTitle');
                const saveBtn = document.getElementById('saveButtonText');
                
                document.getElementById('cardId').value = card.id;
                document.getElementById('columnId').value = card.column_id;
                document.getElementById('clientName').value = card.client_name;
                document.getElementById('whatsapp').value = card.whatsapp;
                document.getElementById('phone').value = card.phone;
                document.getElementById('email').value = card.email;
                document.getElementById('document').value = card.document;
                document.getElementById('demand').value = card.demand;
                document.getElementById('caseType').value = card.case_type;
                document.getElementById('priority').value = card.priority;
                document.getElementById('responsible').value = card.responsible;
                document.getElementById('estimatedValue').value = card.estimated_value;
                
                if (card.expiration_date) {
                    const date = new Date(card.expiration_date);
                    const formattedDate = date.toLocaleDateString('pt-BR');
                    document.getElementById('expirationDate').value = formattedDate;
                }
                
                title.textContent = 'Editar Lead';
                saveBtn.textContent = 'Atualizar Lead';
                
                modal.style.display = 'flex';
            } else {
                alert('Erro: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Erro ao carregar dados do lead');
        });
    }
    
    function saveCard() {
        console.log('Salvando card...');
        const formData = new FormData();
        const cardId = document.getElementById('cardId').value;
        const action = cardId ? 'edit_card' : 'add_card';
        
        formData.append('kanban_action', action);
        if (cardId) {
            formData.append('card_id', cardId);
        }
        
        const columnId = document.getElementById('columnId').value;
        if (!columnId) {
            alert('Selecione uma coluna para o lead!');
            return;
        }
        
        formData.append('column_id', columnId);
        formData.append('client_name', document.getElementById('clientName').value);
        formData.append('whatsapp', document.getElementById('whatsapp').value);
        formData.append('phone', document.getElementById('phone').value);
        formData.append('email', document.getElementById('email').value);
        formData.append('document', document.getElementById('document').value);
        formData.append('demand', document.getElementById('demand').value);
        formData.append('case_type', document.getElementById('caseType').value);
        formData.append('priority', document.getElementById('priority').value);
        formData.append('responsible', document.getElementById('responsible').value);
        formData.append('estimated_value', document.getElementById('estimatedValue').value);
        formData.append('expiration_date', document.getElementById('expirationDate').value);
        
        console.log('Enviando dados:', {
            action: action,
            column_id: columnId,
            client_name: document.getElementById('clientName').value
        });
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => {
            console.log('Resposta recebida');
            return response.json();
        })
        .then(data => {
            console.log('Resposta JSON:', data);
            if (data.success) {
                alert(data.message || (cardId ? 'Lead atualizado com sucesso!' : 'Lead criado com sucesso!'));
                closeModal();
                
                // Atualizar a página para mostrar o novo lead
                setTimeout(() => {
                    window.location.reload();
                }, 500);
            } else {
                alert('Erro: ' + (data.message || 'Erro desconhecido'));
            }
        })
        .catch(error => {
            console.error('Erro na requisição:', error);
            alert('Erro de conexão. Tente novamente.');
        });
    }
    
    function viewCardDetails(cardId) {
        const formData = new FormData();
        formData.append('kanban_action', 'get_card_details');
        formData.append('card_id', cardId);
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const card = data.data.card;
                const notes = data.data.notes;
                const history = data.data.history;
                
                let content = `
                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
                        <div>
                            <h4>Informações do Cliente</h4>
                            <table style="width: 100%; border-collapse: collapse;">
                                <tr>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);"><strong>Nome:</strong></td>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);">${card.client_name}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);"><strong>WhatsApp:</strong></td>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);">
                                        <a href="https://wa.me/55${card.whatsapp}" target="_blank">${card.whatsapp}</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);"><strong>E-mail:</strong></td>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);">${card.email || '-'}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);"><strong>CPF/CNPJ:</strong></td>
                                    <td style="padding: 8px; border-bottom: 1px solid var(--border-color);">${card.document || '-'}</td>
                                </tr>
                            </table>
                            
                            <h4 style="margin-top: 20px;">Demanda</h4>
                            <div style="background: rgba(0,0,0,0.1); padding: 15px; border-radius: 8px;">
                                ${card.demand}
                            </div>
                            
                            <h4 style="margin-top: 20px;">Anotações</h4>
                            <div style="max-height: 200px; overflow-y: auto;">
                `;
                
                if (notes && notes.length > 0) {
                    notes.forEach(note => {
                        content += `
                            <div style="padding: 10px; background: rgba(0,0,0,0.1); margin-bottom: 10px; border-radius: 6px;">
                                <div style="font-size: 12px; color: var(--text-secondary);">
                                    <strong>${note.author}</strong> - ${new Date(note.created_at).toLocaleString('pt-BR')}
                                    <span style="float: right; font-size: 10px; background: var(--accent-primary); padding: 2px 6px; border-radius: 3px;">
                                        ${note.type}
                                    </span>
                                </div>
                                <div style="margin-top: 5px;">${note.note}</div>
                            </div>
                        `;
                    });
                } else {
                    content += '<p>Nenhuma anotação registrada.</p>';
                }
                
                content += `
                            </div>
                        </div>
                        
                        <div>
                            <h4>Detalhes do Caso</h4>
                            <div style="background: rgba(0,0,0,0.1); padding: 15px; border-radius: 8px;">
                                <p><strong>Tipo:</strong> ${card.case_type || '-'}</p>
                                <p><strong>Prioridade:</strong> 
                                    <span style="background: ${getPriorityColor(card.priority)}; color: white; padding: 2px 8px; border-radius: 4px; font-size: 12px;">
                                        ${card.priority}
                                    </span>
                                </p>
                                <p><strong>Responsável:</strong> ${card.responsible || '-'}</p>
                                <p><strong>Valor Estimado:</strong> R$ ${parseFloat(card.estimated_value || 0).toFixed(2).replace('.', ',')}</p>
                                <p><strong>Prazo:</strong> ${card.expiration_date ? new Date(card.expiration_date).toLocaleDateString('pt-BR') : '-'}</p>
                                <p><strong>Criado em:</strong> ${new Date(card.created_at).toLocaleString('pt-BR')}</p>
                                <p><strong>Última atualização:</strong> ${new Date(card.updated_at).toLocaleString('pt-BR')}</p>
                            </div>
                            
                            <div style="margin-top: 20px;">
                                <button class="btn-primary" onclick="editCard(${card.id})" style="width: 100%; margin-bottom: 10px;">
                                    <i class="fas fa-edit"></i> Editar
                                </button>
                                <button class="btn-secondary" onclick="addNoteModal(${card.id})" style="width: 100%; margin-bottom: 10px;">
                                    <i class="fas fa-comment"></i> Nova Anotação
                                </button>
                                <button class="btn-primary" onclick="contactClient('${card.whatsapp}')" style="width: 100%; margin-bottom: 10px;">
                                    <i class="fab fa-whatsapp"></i> Contatar
                                </button>
                            </div>
                        </div>
                    </div>
                `;
                
                document.getElementById('detailsContent').innerHTML = content;
                document.getElementById('detailsModal').style.display = 'flex';
            } else {
                alert('Erro: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Erro ao carregar detalhes do lead');
        });
    }
    
    function getPriorityColor(priority) {
        switch(priority) {
            case 'urgente': return '#ef4444';
            case 'alta': return '#f97316';
            case 'media': return '#eab308';
            case 'baixa': return '#22c55e';
            default: return '#94a3b8';
        }
    }
    
    function moveCard(cardId, columnId, position) {
        const formData = new FormData();
        formData.append('kanban_action', 'move_card');
        formData.append('card_id', cardId);
        formData.append('column_id', columnId);
        formData.append('position', position);
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                updateColumnCounts();
            }
        });
    }
    
    function addNoteModal(cardId) {
        document.getElementById('noteCardId').value = cardId;
        document.getElementById('noteContent').value = '';
        document.getElementById('noteModal').style.display = 'flex';
    }
    
    function saveNote() {
        const formData = new FormData();
        formData.append('kanban_action', 'add_note');
        formData.append('card_id', document.getElementById('noteCardId').value);
        formData.append('note', document.getElementById('noteContent').value);
        formData.append('note_type', document.getElementById('noteType').value);
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Anotação salva com sucesso!');
                closeNoteModal();
                window.location.reload();
            } else {
                alert('Erro: ' + data.message);
            }
        });
    }
    
    function contactClient(whatsapp) {
        if (!whatsapp) {
            alert('Número de WhatsApp não disponível');
            return;
        }
        window.open(`https://wa.me/55${whatsapp}`, '_blank');
    }
    
    function closeModal() {
        document.getElementById('cardModal').style.display = 'none';
    }
    
    function closeDetailsModal() {
        document.getElementById('detailsModal').style.display = 'none';
    }
    
    function closeNoteModal() {
        document.getElementById('noteModal').style.display = 'none';
    }
    
    function updateColumnCounts() {
        document.querySelectorAll('.kanban-column').forEach(column => {
            const columnId = column.getAttribute('data-column-id');
            const counter = column.querySelector('.column-counter');
            const cardsCount = column.querySelectorAll('.kanban-card').length;
            if (counter) {
                counter.textContent = cardsCount;
            }
        });
    }
    
    // Debug helper
    function debug(message) {
        console.log('[DEBUG]', message);
        const debugInfo = document.getElementById('debugInfo');
        if (debugInfo) {
            debugInfo.innerHTML += message + '<br>';
        }
    }
    </script>
</body>
</html>