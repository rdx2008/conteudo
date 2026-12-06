// Verificação de maior idade por selfie, toda no celular: a imagem da câmera
// nunca sai do aparelho. A biblioteca Human (MIT) estima a idade e confere
// se é uma pessoa real na frente da câmera (não foto de tela) e viva.
import { Human } from '@vladmandic/human';

const form = document.querySelector('[data-age-form]');

if (form) {
    const t = JSON.parse(form.dataset.strings);
    const minAge = Number(form.dataset.min);
    const start = form.querySelector('[data-start]');
    const status = document.querySelector('[data-status]');
    const cam = document.querySelector('[data-cam]');
    const video = document.querySelector('[data-video]');

    const SAMPLES = 8;
    const TIMEOUT_MS = 20000;

    const human = new Human({
        modelBasePath: form.dataset.models,
        backend: 'webgl',
        debug: false,
        cacheSensitivity: 0,
        filter: { enabled: true, equalization: true },
        face: {
            enabled: true,
            detector: { rotation: false, maxDetected: 1, minConfidence: 0.5 },
            mesh: { enabled: true },
            iris: { enabled: false },
            emotion: { enabled: false },
            description: { enabled: true },
            antispoof: { enabled: true },
            liveness: { enabled: true },
        },
        body: { enabled: false },
        hand: { enabled: false },
        object: { enabled: false },
        gesture: { enabled: false },
        segmentation: { enabled: false },
    });

    const say = (text) => (status.textContent = text);
    const median = (list) => {
        const s = [...list].sort((a, b) => a - b);
        return s[Math.floor(s.length / 2)];
    };
    const stop = () => video.srcObject?.getTracks().forEach((track) => track.stop());

    const submit = (result, age) => {
        stop();
        form.querySelector('[data-result]').value = result;
        form.querySelector('[data-age]').value = age ?? '';
        form.submit();
    };

    async function run() {
        start.disabled = true;
        say(t.loading);

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 640 } }, audio: false });
            video.srcObject = stream;
            cam.hidden = false;
            await video.play();
        } catch {
            say(t.nocam);
            start.disabled = false;
            return;
        }

        try {
            say(t.models);
            await human.load();
            await human.warmup();
        } catch {
            stop();
            say(t.error);
            start.disabled = false;
            return;
        }

        say(t.center);
        const ages = [];
        let seen = 0;
        let spoof = 0;
        const began = performance.now();

        while (performance.now() - began < TIMEOUT_MS) {
            const res = await human.detect(video);
            const face = res.face?.[0];

            if (face && face.score > 0.6 && typeof face.age === 'number') {
                seen++;

                // Foto de tela ou rosto "parado": não conta.
                if ((face.real ?? 0) < 0.5 || (face.live ?? 0) < 0.5) {
                    spoof++;
                } else {
                    ages.push(face.age);
                    say(t.hold);
                }

                if (ages.length >= SAMPLES) {
                    break;
                }
            }

            await new Promise((r) => setTimeout(r, 120));
        }

        if (ages.length >= SAMPLES) {
            const age = Math.round(median(ages));

            if (age >= minAge) {
                cam.classList.add('is-ok');
                say(t.ok);
                submit('ok', age);
            } else {
                say(t.checking);
                submit('fail', age);
            }

            return;
        }

        // Rosto visto, mas sempre como foto/tela: conta como tentativa.
        if (seen >= SAMPLES && spoof >= SAMPLES) {
            say(t.checking);
            submit('fail', null);

            return;
        }

        // Não achou o rosto direito: tenta de novo sem gastar tentativa.
        stop();
        cam.hidden = true;
        say(t.noface);
        start.disabled = false;
    }

    start.addEventListener('click', run);
}
