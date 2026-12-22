<?php

namespace App\Console\Commands;

use App\Services\CollectiveBackfillService;
use Illuminate\Console\Command;

class BackfillCollectivesCommand extends Command
{
    protected $signature = 'app:backfill-collectives
                            {--dry-run : Apenas simula, sem gravar nada}';

    protected $description = 'Converte agentes-CNPJ da importação de planilha em coletivos e vincula aos projetos';

    public function handle(CollectiveBackfillService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('Modo simulação (--dry-run): nada será gravado.');
        }

        $summary = $service->run($dryRun, function (array $r) use ($dryRun) {
            $this->line(sprintf(
                '%s agente #%d -> coletivo %s | cenário %s | projetos vinculados: %d | pendentes: %d | agente %s',
                $dryRun ? '[simulação]' : '[ok]',
                $r['agent_id'],
                $r['collective_id'] ? '#'.$r['collective_id'] : '(a criar)',
                $r['scenario'],
                $r['linked'],
                $r['pending'],
                $r['deleted'] ? 'removido' : 'mantido',
            ));
        });

        $this->newLine();
        $this->info(sprintf(
            'Resumo: %d convertido(s), %d projeto(s) vinculado(s) a agente individual, %d pendente(s) (agente-CNPJ mantido), %d ignorado(s), %d agente(s) removido(s).',
            $summary['converted'],
            $summary['linked'],
            $summary['pending'],
            $summary['skipped'],
            $summary['deleted'],
        ));

        return self::SUCCESS;
    }
}
