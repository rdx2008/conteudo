// Teste de carga do lançamento (Fase 9), só com leituras públicas: não
// cria agendamento, pedido nem cadastro. Rode de uma máquina FORA da VPS.
//
//   k6 run \
//     -e PLATAFORMA=https://plataforma.com.br \
//     -e SITE=https://demo.plataforma.com.br \
//     -e SERVICO=1 \
//     -e DIRETORIO=https://diretorio.com.br \
//     docs/carga/k6-lancamento.js
//
// SITE deve ser uma profissional de teste com o módulo de agenda ativo.
// Durante o teste, acompanhe CPU e memória da VPS (Coolify > Server ou
// `htop`), porque ela também roda Jitsi e Evolution.
import http from 'k6/http';
import { check, group, sleep } from 'k6';

const PLATAFORMA = __ENV.PLATAFORMA;
const SITE = __ENV.SITE;
const SERVICO = __ENV.SERVICO || '';
const DIRETORIO = __ENV.DIRETORIO || '';

export const options = {
    scenarios: {
        // Sobe até 50 visitantes simultâneos, segura e desce.
        visitantes: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: '1m', target: 10 },
                { duration: '3m', target: 50 },
                { duration: '3m', target: 50 },
                { duration: '1m', target: 0 },
            ],
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'], // menos de 1% de erro
        http_req_duration: ['p(95)<800'], // 95% abaixo de 800 ms
        'http_req_duration{pagina:agenda}': ['p(95)<1200'],
    },
};

function hoje(offset) {
    const d = new Date(Date.now() + offset * 86400000);
    return d.toISOString().slice(0, 10);
}

function pagina(url, nome) {
    const res = http.get(url, { tags: { pagina: nome }, redirects: 2 });
    check(res, { [`${nome} 200`]: (r) => r.status === 200 });
    return res;
}

export default function () {
    group('site da profissional', () => {
        pagina(`${SITE}/`, 'site');
        sleep(1);
        pagina(`${SITE}/l`, 'link-na-bio');
        sleep(1);
        // Calcular horários livres é a consulta mais pesada do público.
        const servico = SERVICO ? `servico=${SERVICO}&` : '';
        pagina(`${SITE}/agendar?${servico}data=${hoje(1 + Math.floor(Math.random() * 5))}`, 'agenda');
    });

    sleep(1);

    group('plataforma', () => {
        pagina(`${PLATAFORMA}/`, 'home');
        if (Math.random() < 0.2) {
            pagina(`${PLATAFORMA}/seja-profissional`, 'cadastro');
        }
    });

    if (DIRETORIO) {
        sleep(1);
        pagina(`${DIRETORIO}/`, 'diretorio');
    }

    sleep(2 + Math.random() * 3);
}
