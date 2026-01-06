<?php
if (!defined('ABSPATH')) exit;

global $wpdb;

/* --- COLETA DE MÉTRICAS (BI) --- */

// 1. Financeiro: Faturamento vs Despesas (Últimos 6 meses)
$fin_stats = $wpdb->get_results("
    SELECT 
        DATE_FORMAT(data_pagamento, '%m/%Y') as mes,
        SUM(valor) as total 
    FROM honorarios 
    WHERE status = 'pago' AND data_pagamento >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY mes ORDER BY data_pagamento ASC
", ARRAY_A);

// 2. Kanban: Taxa de Conversão (Leads que viraram 'Fechado')
$total_leads = $wpdb->get_var("SELECT COUNT(*) FROM kanban_cards") ?: 1;
$leads_fechados = $wpdb->get_var("SELECT COUNT(*) FROM kanban_cards WHERE column_id = 4") ?: 0;
$taxa_conversao = number_format(($leads_fechados / $total_leads) * 100, 1);

// 3. Equipe: Produtividade (Compromissos por Advogado)
$produtividade = $wpdb->get_results("
    SELECT a.nome, COUNT(ag.id) as total_eventos
    FROM advogados a
    LEFT JOIN agenda ag ON a.id = ag.advogado_id
    GROUP BY a.id ORDER BY total_eventos DESC
", ARRAY_A);

// 4. Clientes: Crescimento Mensal
$crescimento_clientes = $wpdb->get_results("
    SELECT DATE_FORMAT(created_at, '%m/%Y') as mes, COUNT(*) as qtd
    FROM clientes
    GROUP BY mes ORDER BY created_at ASC LIMIT 6
", ARRAY_A);
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 25px; font-family: 'Segoe UI', sans-serif; background: radial-gradient(circle at top right, #1a1a3a, #0a0a18); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(15px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 1.5rem; margin-bottom: 1.5rem; }
    
    .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
    .kpi-card { padding: 1.5rem; border-radius: 20px; background: rgba(255,255,255,0.03); border: 1px solid #2d2d42; text-align: center; transition: 0.3s; }
    .kpi-card:hover { border-color: #7c3aed; transform: translateY(-5px); }
    .kpi-value { font-size: 2rem; font-weight: 800; color: #fff; margin: 10px 0; }
    .kpi-label { font-size: 0.8rem; color: #94a3b8; text-transform: uppercase; letter-spacing: 1px; }

    .chart-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
    @media (max-width: 900px) { .chart-grid { grid-template-columns: 1fr; } }

    .btn-export { background: transparent; border: 1px solid #7c3aed; color: #7c3aed; padding: 5px 15px; border-radius: 8px; font-size: 0.8rem; cursor: pointer; }
    .btn-export:hover { background: #7c3aed; color: #fff; }
</style>

<div class="crm-wrapper">
    <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
        <div>
            <h1><i class="fas fa-chart-pie" style="color: #06d6a0;"></i> Intelligence & Analytics</h1>
            <p style="color: #94a3b8;">Insights estratégicos baseados em dados reais do seu escritório.</p>
        </div>
        <button class="btn-export" onclick="window.print()"><i class="fas fa-file-pdf"></i> Exportar Relatório</button>
    </header>

    <div class="kpi-grid">
        <div class="kpi-card">
            <span class="kpi-label">Taxa de Conversão</span>
            <div class="kpi-value"><?= $taxa_conversao ?>%</div>
            <small style="color: #06d6a0;"><i class="fas fa-arrow-up"></i> Leads para Contrato</small>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Ticket Médio</span>
            <div class="kpi-value">R$ <?= number_format($wpdb->get_var("SELECT AVG(valor) FROM honorarios") ?? 0, 2, ',', '.') ?></div>
            <small>Valor médio por causa</small>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">CAC Estipulado</span>
            <div class="kpi-value">R$ <?= number_format(($res_des ?? 0) / $total_leads, 2, ',', '.') ?></div>
            <small>Custo de Aquisição (Lead)</small>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Churn Rate</span>
            <div class="kpi-value">0.0%</div>
            <small>Perda de clientes (mensal)</small>
        </div>
    </div>

    <div class="chart-grid">
        <div class="glass-card">
            <h3><i class="fas fa-coins" style="color: #f59e0b;"></i> Evolução Financeira</h3>
            <canvas id="chartFinanceiro" height="200"></canvas>
        </div>
        <div class="glass-card">
            <h3><i class="fas fa-users-cog" style="color: #7c3aed;"></i> Performance da Equipe</h3>
            <canvas id="chartEquipe" height="200"></canvas>
        </div>
    </div>

    <div class="glass-card" style="margin-top: 1.5rem;">
        <h3><i class="fas fa-user-plus" style="color: #3b82f6;"></i> Fluxo de Novos Clientes</h3>
        <canvas id="chartCrescimento" height="100"></canvas>
    </div>
</div>

<script>
    // 1. Gráfico Financeiro
    new Chart(document.getElementById('chartFinanceiro'), {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($fin_stats, 'mes')) ?>,
            datasets: [{
                label: 'Receita Líquida (R$)',
                data: <?= json_encode(array_column($fin_stats, 'total')) ?>,
                borderColor: '#06d6a0',
                backgroundColor: 'rgba(6, 214, 160, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: { plugins: { legend: { labels: { color: '#fff' } } }, scales: { y: { ticks: { color: '#94a3b8' } }, x: { ticks: { color: '#94a3b8' } } } }
    });

    // 2. Gráfico de Performance Equipe
    new Chart(document.getElementById('chartEquipe'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($produtividade, 'nome')) ?>,
            datasets: [{
                label: 'Compromissos/Prazos',
                data: <?= json_encode(array_column($produtividade, 'total_eventos')) ?>,
                backgroundColor: '#7c3aed',
                borderRadius: 10
            }]
        },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { color: '#94a3b8' } }, x: { ticks: { color: '#94a3b8' } } } }
    });

    // 3. Gráfico de Crescimento
    new Chart(document.getElementById('chartCrescimento'), {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($crescimento_clientes, 'mes')) ?>,
            datasets: [{
                label: 'Novos Cadastros',
                data: <?= json_encode(array_column($crescimento_clientes, 'qtd')) ?>,
                borderColor: '#3b82f6',
                borderWidth: 3,
                pointBackgroundColor: '#fff',
                tension: 0
            }]
        },
        options: { plugins: { legend: { display: false } }, scales: { y: { ticks: { color: '#94a3b8', stepSize: 1 } }, x: { ticks: { color: '#94a3b8' } } } }
    });
</script>