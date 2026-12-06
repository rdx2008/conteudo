// Copia só os modelos da Human usados na verificação de idade (rosto,
// idade, foto de tela e prova de vida) para public/build, que vai no deploy.
import { copyFileSync, mkdirSync } from 'node:fs';

const from = 'node_modules/@vladmandic/human/models';
const to = 'public/build/human-models';
const models = ['blazeface', 'facemesh', 'faceres', 'antispoof', 'liveness'];

mkdirSync(to, { recursive: true });
for (const name of models) {
    for (const ext of ['json', 'bin']) {
        copyFileSync(`${from}/${name}.${ext}`, `${to}/${name}.${ext}`);
    }
}
console.log(`Human: ${models.length} modelos copiados para ${to}`);
