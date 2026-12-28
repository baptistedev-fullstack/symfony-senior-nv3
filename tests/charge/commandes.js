// 50 personnes ont chacune une boîte dans leur panier, puis commandent au même moment. Lancé par tests/verifier-charge.sh.
import http from 'k6/http';
import exec from 'k6/execution';
import { Counter, Trend } from 'k6/metrics';

const PEOPLE = 50;
const placed = new Counter('commandes');
const others = new Counter('autres');
const broken = new Counter('erreurs_5xx');
const started = new Trend('departs', true);
const answered = new Trend('reponses', true);

const site = __ENV.SITE;
// Ce que le navigateur envoie avec un formulaire du site.
const headers = { Origin: site };

export const options = {
    scenarios: { commandes: { executor: 'per-vu-iterations', vus: PEOPLE, iterations: 1, maxDuration: '45s' } },
    thresholds: {
        commandes: [`count==${PEOPLE}`],
        autres: ['count==0'],
        erreurs_5xx: ['count==0'],
        // Tous dans la même seconde : étalées, les commandes passeraient sans se gêner et ne prouveraient rien.
        departs: ['max<1000'],
    },
};

// Avant la salve : elle ne contient ainsi que des commandes.
export function setup() {
    const carts = Array.from({ length: PEOPLE }, () => {
        // Un cookie par personne.
        const jar = new http.CookieJar();
        const products = http.get(`${site}/`, { jar });
        const added = http.post(
            `${site}/panier/ajouter`,
            { ref: 'BOITE', quantity: '1', _token: products.html().find('input[name="_token"]').attr('value') },
            { headers, jar, redirects: 0 },
        );
        const cart = added.cookies.cart?.[0].value;
        const form = http.get(`${site}/panier`, { jar }).html();
        const field = (name) => form.find(`input[name="${name}"]`).attr('value');
        const fields = { cart: field('cart'), version: field('version'), total: field('total'), _token: field('_token') };
        if (added.status !== 303 || !cart || fields.cart !== cart || fields.total !== '1250') {
            throw new Error(`panier non préparé : statut ${added.status}, total ${fields.total}`);
        }

        return fields;
    });
    if (new Set(carts.map(({ cart }) => cart)).size !== PEOPLE) {
        throw new Error('deux personnes ont le même panier');
    }

    return { carts, ready: Date.now() };
}

export default function ({ carts, ready }) {
    const fields = carts[exec.vu.idInTest - 1];
    started.add(Date.now() - ready);
    const response = http.post(`${site}/commander`, fields, { headers, cookies: { cart: fields.cart }, redirects: 0 });
    answered.add(response.timings.duration);
    if (response.status >= 500) {
        broken.add(1);
    }
    const accepted = response.status === 303 && /\/commande\/C-[0-9A-Z]{16}$/.test(response.headers.Location ?? '');
    (accepted ? placed : others).add(1);
}

export function handleSummary({ metrics }) {
    const count = (name) => metrics[name]?.values.count ?? 0;
    const departures = metrics.departs?.values ?? { min: 0, max: 0 };

    return {
        stdout: `${count('commandes')} commandes acceptées (303), ${count('autres')} autre réponse, ${count('erreurs_5xx')} erreur 5xx ; départs en ${Math.round(departures.max - departures.min)} ms, réponse la plus lente en ${Math.round(metrics.reponses?.values.max ?? 0)} ms\n`,
    };
}
