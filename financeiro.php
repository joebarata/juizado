<?php
if (!defined('ABSPATH')) exit;

global $wpdb;

// Nomes das tabelas (ajuste se o prefixo do seu banco for diferente de wp_)
$tab_honorarios = 'honorarios';
$tab_despesas   = 'despesas';
$tab_clientes   = 'clientes';

/* --- LÓGICA DE PROCESSAMENTO (AÇÕES POST) --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Inserir Novo Honorário
    if (isset($_POST['novo_honorario'])) {
        $valor = floatval(str_replace(['R$', '.', ','], ['', '', '.'], $_POST['valor']));
        $wpdb->insert($tab_honorarios, [
            'cliente_id' => intval($_POST['cliente_id']),
            'valor'      => $valor,
            'status'     => sanitize_text_field($_POST['status']),
            'descricao'  => sanitize_textarea_field($_POST['descricao']),
            'forma_pagamento' => sanitize_text_field($_POST['forma_pagamento'] ?? 'avista'),
            'data_pagamento'  => !empty($_POST['data_pagamento']) ? $_POST['data_pagamento'] : null
        ]);
        echo "<script>window.location.href='admin.php?page=crm-financeiro';</script>";
        exit;
    }

    // Inserir Nova Despesa
    if (isset($_POST['nova_despesa'])) {
        $valor_d = floatval(str_replace(['R$', '.', ','], ['', '', '.'], $_POST['valor']));
        $wpdb->insert($tab_despesas, [
            'descricao' => sanitize_text_field($_POST['descricao']),
            'valor'     => $valor_d,
            'categoria' => sanitize_text_field($_POST['categoria']),
            'data'      => !empty($_POST['data']) ? $_POST['data'] : current_time('mysql')
        ]);
        echo "<script>window.location.href='admin.php?page=crm-financeiro';</script>";
        exit;
    }
}

/* --- LÓGICA DE EXCLUSÃO --- */
if (isset($_GET['excluir_h'])) {
    $wpdb->delete($tab_honorarios, ['id' => intval($_GET['excluir_h'])]);
    echo "<script>window.location.href='admin.php?page=crm-financeiro';</script>";
}

/* --- BUSCA DE DADOS PARA A TELA --- */
$res_rec = $wpdb->get_var("SELECT SUM(valor) FROM $tab_honorarios WHERE status = 'pago'") ?? 0;
$res_pen = $wpdb->get_var("SELECT SUM(valor) FROM $tab_honorarios WHERE status = 'pendente'") ?? 0;
$res_des = $wpdb->get_var("SELECT SUM(valor) FROM $tab_despesas") ?? 0;
$saldo = $res_rec - $res_des;

$lista_h = $wpdb->get_results("SELECT h.*, c.nome as cliente_nome FROM $tab_honorarios h LEFT JOIN $tab_clientes c ON h.cliente_id = c.id ORDER BY h.id DESC", ARRAY_A);
$lista_cli = $wpdb->get_results("SELECT id, nome FROM $tab_clientes ORDER BY nome", ARRAY_A);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 20px; font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #0a0a18 0%, #0f0f23 100%); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(10px); border: 1px solid #2d2d42; border-radius: 16px; padding: 1.5rem; margin-bottom: 1.5rem; }
    .resumo-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
    .mini-card { padding: 1rem; border-radius: 12px; border-left: 4px solid #7c3aed; background: rgba(255,255,255,0.05); text-align: center; }
    input, select, textarea { background: rgba(15, 15, 35, 0.5) !important; color: white !important; border: 1px solid #2d2d42 !important; }
    .btn-save { background: #7c3aed; border: none; color: white; padding: 10px 20px; border-radius: 8px; cursor: pointer; width: 100%; }
    table { width: 100%; border-collapse: collapse; }
    th { color: #7c3aed; text-align: left; padding: 12px; }
    td { padding: 12px; border-top: 1px solid #2d2d42; }
</style>

<div class="crm-wrapper">
    <h1>💰 Financeiro Profissional</h1>

    <div class="resumo-cards">
        <div class="mini-card" style="border-color: #10b981;">
            <small>RECEBIDOS</small>
            <div style="font-size: 1.5rem; font-weight: bold; color: #10b981;">R$ <?= number_format($res_rec, 2, ',', '.') ?></div>
        </div>
        <div class="mini-card" style="border-color: #f59e0b;">
            <small>PENDENTES</small>
            <div style="font-size: 1.5rem; font-weight: bold; color: #f59e0b;">R$ <?= number_format($res_pen, 2, ',', '.') ?></div>
        </div>
        <div class="mini-card" style="border-color: #ef4444;">
            <small>DESPESAS</small>
            <div style="font-size: 1.5rem; font-weight: bold; color: #ef4444;">R$ <?= number_format($res_des, 2, ',', '.') ?></div>
        </div>
        <div class="mini-card">
            <small>SALDO EM CONTA</small>
            <div style="font-size: 1.5rem; font-weight: bold;">R$ <?= number_format($saldo, 2, ',', '.') ?></div>
        </div>
    </div>

    <div class="glass-card">
        <h3>Lançar Honorário</h3>
        <form method="POST">
            <input type="hidden" name="novo_honorario" value="1">
            <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 15px;">
                <select name="cliente_id" required>
                    <option value="">Selecione o Cliente</option>
                    <?php foreach($lista_cli as $cli): ?>
                        <option value="<?= $cli['id'] ?>"><?= esc_html($cli['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="valor" placeholder="Valor R$" required oninput="mascaraMoeda(this)">
                <select name="status">
                    <option value="pendente">Pendente</option>
                    <option value="pago">Pago</option>
                </select>
            </div>
            <button type="submit" class="btn-save" style="margin-top: 15px;">Registrar Honorário</button>
        </form>
    </div>

    <div class="glass-card">
        <h3>Últimos Honorários</h3>
        <table>
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th>Valor</th>
                    <th>Status</th>
                    <th>Ação</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($lista_h as $h): ?>
                <tr>
                    <td><?= esc_html($h['cliente_nome']) ?></td>
                    <td>R$ <?= number_format($h['valor'], 2, ',', '.') ?></td>
                    <td>
                        <mark style="background: <?= $h['status'] == 'pago' ? '#10b981' : '#f59e0b' ?>; color: white;">
                            <?= strtoupper($h['status']) ?>
                        </mark>
                    </td>
                    <td>
                        <a href="admin.php?page=crm-financeiro&excluir_h=<?= $h['id'] ?>" onclick="return confirm('Excluir este lançamento?')" style="color: #ef4444;">
                            <i class="fas fa-trash"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function mascaraMoeda(i) {
    let v = i.value.replace(/\D/g,'');
    v = (v/100).toFixed(2) + '';
    v = v.replace(".", ",");
    v = v.replace(/(\d)(\d{3})(\d{3}),/g, "$1.$2.$3,");
    v = v.replace(/(\d)(\d{3}),/g, "$1.$2,");
    i.value = "R$ " + v;
}
</script>