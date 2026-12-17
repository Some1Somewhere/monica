/**
 * The people of a vault around its owner. Distance says how close they are in the chosen month, and
 * each person keeps one direction, next to whoever introduced them.
 */
const SVG = 'http://www.w3.org/2000/svg';
const SIZE = 920;
const CENTRE_GAP = 88;
const STEP = 3.6;
const NO_SCORE = 50;
const CLOSE = 65;
const CROWD = 60;
const TOP_GAP = 0.17;
const SETTLING_ROUNDS = 220;
const PLAY_INTERVAL = 420;
const LONGEST_PLAY_STEP = 3;

const svg = (tag, attributes = {}) => {
    const node = document.createElementNS(SVG, tag);
    Object.entries(attributes).forEach(([name, value]) => node.setAttribute(name, value));
    return node;
};

const distanceFor = (score) => CENTRE_GAP + (100 - score) * STEP;

const curve = (a, b) => `M${a.x} ${a.y}Q${((a.x + b.x) / 2) * 1.13} ${((a.y + b.y) / 2) * 1.13} ${b.x} ${b.y}`;

export default (graph) => {
    // The drawing is kept out of Alpine, which would otherwise watch every node of it.
    const nodes = new Map();
    const edges = [];
    let timer = null;
    let observer = null;
    let view = { x: 0, y: 0, zoom: 1 };

    return {
        byId: Object.fromEntries(graph.people.map((person) => [person.id, person])),
        group: '',
        least: graph.people.length > CROWD ? CLOSE : 0,
        showsRelationships: false,
        showsMyLines: false,
        chosenId: null,
        isPlaying: false,
        month: 0,
        firstMonth: 0,
        lastMonth: 0,

        init() {
            this.lastMonth = this.monthNumber(graph.now);
            this.firstMonth = Math.min(this.lastMonth, ...graph.people.map((person) => this.monthNumber(person.month)));
            this.month = this.lastMonth;
            this.build();
            this.$watch('month', () => this.draw());
            this.$watch('group', () => this.draw());
            this.$watch('least', () => this.draw());
            this.$watch('chosenId', () => this.draw());
            this.$watch('showsRelationships', () => this.draw());
            this.$watch('showsMyLines', () => this.draw());
            observer = new ResizeObserver(() => this.draw());
            observer.observe(this.$refs.drawing);
        },

        destroy() {
            this.stop();
            observer?.disconnect();
        },

        monthNumber(month) {
            const [year, number] = month.split('-').map(Number);
            return year * 12 + number - 1;
        },

        monthName(number) {
            return new Date(Math.floor(number / 12), number % 12).toLocaleDateString(graph.locale, { month: 'short', year: 'numeric' });
        },

        get person() {
            return this.byId[this.chosenId] ?? null;
        },

        /** The people met by the chosen month who are close enough, and whoever led to one of them. */
        get present() {
            const met = graph.people.filter((person) => this.monthNumber(person.month) <= this.month);
            const wanted = new Set(
                met
                    .filter((person) => person.id === this.chosenId || (this.scoreOf(person)?.score ?? NO_SCORE) >= this.least)
                    .flatMap((person) => this.pathTo(person)),
            );
            return met
                .filter((person) => wanted.has(person))
                .sort((a, b) => (this.scoreOf(b)?.score ?? -1) - (this.scoreOf(a)?.score ?? -1) || a.name.localeCompare(b.name));
        },

        get closest() {
            return this.present.filter((person) => this.scoreOf(person)).slice(0, 8);
        },

        get connectors() {
            const counts = new Map();
            this.present.forEach((person) =>
                this.pathTo(person).slice(0, -1).forEach((step) => counts.set(step.id, (counts.get(step.id) ?? 0) + 1)),
            );
            return [...counts].sort((a, b) => b[1] - a[1]).slice(0, 4).map(([id, count]) => ({ person: this.byId[id], count }));
        },

        scoreOf(person) {
            return person.scores.findLast((score) => this.monthNumber(score.month) <= this.month) ?? person.scores[0] ?? null;
        },

        pathTo(person) {
            const path = [];
            for (let step = person; step && !path.includes(step); step = this.byId[step.through]) {
                path.unshift(step);
            }
            return path;
        },

        introducedBy(person) {
            return graph.people.filter((other) => other.through === person.id);
        },

        linksOf(person) {
            return graph.links
                .filter((link) => link.a === person.id || link.b === person.id)
                .map((link) => ({ person: this.byId[link.a === person.id ? link.b : link.a], label: link.label }));
        },

        choose(person) {
            this.chosenId = person === null || person.id === this.chosenId ? null : person.id;
            if (this.person && this.monthNumber(this.person.month) > this.month) {
                this.month = this.monthNumber(this.person.month);
            }
        },

        stop() {
            clearInterval(timer);
            this.isPlaying = false;
        },

        togglePlaying() {
            if (this.isPlaying) {
                this.stop();
                return;
            }
            if (this.month >= this.lastMonth) {
                this.month = this.firstMonth;
            }
            const changes = graph.people
                .flatMap((person) => [person.month, ...person.scores.map((score) => score.month)])
                .map((month) => this.monthNumber(month))
                .sort((a, b) => a - b);
            this.isPlaying = true;
            timer = setInterval(() => {
                const next = changes.find((month) => month > this.month) ?? this.lastMonth;
                this.month = Math.min(next, this.month + LONGEST_PLAY_STEP, this.lastMonth);
                if (this.month >= this.lastMonth) {
                    this.stop();
                }
            }, PLAY_INTERVAL);
        },

        zoomBy(factor) {
            view.zoom = Math.max(1, Math.min(6, view.zoom * factor));
            const chosen = this.chosenId && nodes.get(this.chosenId);
            if (factor > 1 && chosen) {
                view.x = chosen.x;
                view.y = chosen.y;
            }
            this.draw();
        },

        /** Gives every person a direction for life, with whoever they introduced on both sides of them. */
        directions() {
            const order = [];
            const walk = (person) => {
                if (order.includes(person) || walking.has(person)) {
                    return;
                }
                walking.add(person);
                const introduced = this.introducedBy(person).sort((a, b) => a.month.localeCompare(b.month));
                const half = Math.ceil(introduced.length / 2);
                introduced.slice(0, half).forEach(walk);
                order.push(person);
                introduced.slice(half).forEach(walk);
            };
            const walking = new Set();
            const first = (person) => person.groups[0] ?? '';
            graph.people
                .filter((person) => !this.byId[person.through])
                .sort((a, b) => first(a).localeCompare(first(b)) || a.month.localeCompare(b.month))
                .forEach(walk);
            graph.people.forEach(walk);
            const spread = 2 * Math.PI - 2 * TOP_GAP;
            return new Map(order.map((person, index) => [person.id, TOP_GAP - Math.PI / 2 + (index / Math.max(1, order.length - 1)) * spread]));
        },

        shortNames() {
            const count = (name) => graph.people.filter((person) => person.shortName === name).length;
            return new Map(graph.people.map((person) => {
                const last = person.name.split(' ').slice(1).join(' ');
                return [person.id, count(person.shortName) > 1 && last ? `${person.shortName} ${last.slice(0, 3)}` : person.shortName];
            }));
        },

        build() {
            const drawing = this.$refs.drawing;
            const directions = this.directions();
            const names = this.shortNames();

            graph.bands.slice(0, -1).forEach((band) => drawing.append(svg('circle', { class: 'ring', r: distanceFor(band.from) })));

            graph.people.forEach((person) => {
                const introducer = this.byId[person.through];
                edges.push({ from: introducer?.id ?? null, to: person.id, isRelationship: false, path: svg('path', { class: 'edge is-absent' }) });
            });
            graph.links.forEach((link) => edges.push({ from: link.a, to: link.b, isRelationship: true, path: svg('path', { class: 'edge is-relationship is-absent' }) }));
            drawing.append(...edges.map((edge) => edge.path));

            const you = svg('text', { class: 'me-name', 'font-size': 14 });
            you.textContent = graph.you;
            drawing.append(svg('circle', { class: 'me', r: 24 }), you);

            graph.people.forEach((person) => {
                const element = svg('g', { class: 'person is-absent', role: 'button', tabindex: -1 });
                const node = { element, dot: svg('circle', { class: 'dot' }), estimate: svg('circle', { class: 'estimate' }), label: svg('text'), angle: directions.get(person.id), name: names.get(person.id), x: 0, y: 0 };
                node.label.textContent = node.name;
                element.append(node.dot, node.estimate, node.label);
                element.addEventListener('click', () => this.choose(person));
                element.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        this.choose(person);
                    }
                });
                nodes.set(person.id, node);
                drawing.append(element);
            });

            this.letItBeDragged(drawing);
        },

        letItBeDragged(drawing) {
            let start = null;
            drawing.addEventListener('pointerdown', (event) => {
                start = view.zoom > 1 ? { x: event.clientX, y: event.clientY, view: { ...view } } : null;
            });
            drawing.addEventListener('pointermove', (event) => {
                if (start === null || event.buttons === 0) {
                    return;
                }
                const unit = SIZE / view.zoom / Math.min(drawing.clientWidth, drawing.clientHeight);
                const limit = SIZE / 2;
                view.x = Math.max(-limit, Math.min(limit, start.view.x - (event.clientX - start.x) * unit));
                view.y = Math.max(-limit, Math.min(limit, start.view.y - (event.clientY - start.y) * unit));
                this.frame();
            });
        },

        frame() {
            const drawing = this.$refs.drawing;
            const side = SIZE / view.zoom;
            if (view.zoom === 1) {
                view.x = 0;
                view.y = 0;
            }
            drawing.setAttribute('viewBox', `${view.x - side / 2} ${view.y - side / 2} ${side} ${side}`);
            drawing.style.touchAction = view.zoom > 1 ? 'none' : 'auto';
        },

        /** Moves people apart until no two names share a place, pulling each back to its distance. */
        settle(people, scale, textSize) {
            const placed = people.map((person) => {
                const score = this.scoreOf(person)?.score ?? NO_SCORE;
                const node = nodes.get(person.id);
                const distance = distanceFor(score);
                return Object.assign(node, { radius: (6 + score * 0.095) * Math.min(scale, 1.5), distance, x: distance * Math.cos(node.angle), y: distance * Math.sin(node.angle) });
            });

            for (let round = 0; round < SETTLING_ROUNDS; round++) {
                for (let i = 0; i < placed.length; i++) {
                    for (let j = i + 1; j < placed.length; j++) {
                        const a = placed[i];
                        const b = placed[j];
                        const x = b.x - a.x;
                        const y = (b.y - a.y) * 1.25;
                        const apart = Math.hypot(x, y) || 0.01;
                        const wanted = a.radius + b.radius + textSize + 14;
                        if (apart < wanted) {
                            const push = ((wanted - apart) / apart) * 0.3;
                            a.x -= x * push;
                            a.y -= y * push;
                            b.x += x * push;
                            b.y += y * push;
                        }
                    }
                }
                placed.forEach((node) => {
                    const pull = 1 + (node.distance / (Math.hypot(node.x, node.y) || 1) - 1) * 0.5;
                    node.x *= pull;
                    node.y *= pull;
                });
            }
        },

        draw() {
            const drawing = this.$refs.drawing;
            const shown = Math.min(drawing.clientWidth, drawing.clientHeight);
            if (shown === 0) {
                return;
            }
            this.frame();

            const unit = SIZE / view.zoom / shown;
            const textSize = Math.min(26, 12 * unit);
            const present = this.present;
            const presentIds = new Set(present.map((person) => person.id));
            const chosen = this.person;
            const path = new Set(chosen ? this.pathTo(chosen).map((person) => person.id) : []);
            const around = new Set(chosen ? [...path, ...this.introducedBy(chosen).map((person) => person.id), ...this.linksOf(chosen).map((link) => link.person.id)] : []);
            const isLit = (id) => (!chosen || around.has(id)) && (this.group === '' || this.byId[id].groups.includes(this.group));
            const leads = new Set(present.filter((person) => this.byId[person.through]).map((person) => person.through));

            this.settle(present, unit, textSize);
            this.drawPeople(present, presentIds, isLit, textSize);

            edges.forEach((edge) => {
                const isPresent = presentIds.has(edge.to) && (edge.from === null || presentIds.has(edge.from));
                const isOnThePath = !edge.isRelationship && path.has(edge.to);
                const isWanted = edge.isRelationship
                    ? this.showsRelationships || edge.from === this.chosenId || edge.to === this.chosenId
                    : edge.from !== null || this.showsMyLines || leads.has(edge.to) || isOnThePath;
                edge.path.classList.toggle('is-absent', !(isPresent && isWanted));
                if (!isPresent || !isWanted) {
                    return;
                }
                edge.path.setAttribute('d', curve(edge.from === null ? { x: 0, y: 0 } : nodes.get(edge.from), nodes.get(edge.to)));
                edge.path.classList.toggle('is-on-the-path', isOnThePath);
                edge.path.classList.toggle('is-faded', !isOnThePath && !(isLit(edge.to) && (edge.from === null || isLit(edge.from))));
            });
        },

        drawPeople(present, presentIds, isLit, textSize) {
            const taken = [];
            const ordered = [...present].sort((a, b) => (b.id === this.chosenId) - (a.id === this.chosenId));

            graph.people.filter((person) => !presentIds.has(person.id)).forEach((person) => {
                nodes.get(person.id).element.classList.add('is-absent');
                nodes.get(person.id).element.setAttribute('tabindex', -1);
            });

            ordered.forEach((person) => {
                const node = nodes.get(person.id);
                const score = this.scoreOf(person);
                const band = graph.bands.findIndex((entry) => (score?.score ?? NO_SCORE) >= entry.from);
                const lit = isLit(person.id);
                const width = node.name.length * textSize * 0.29 + 2;
                const top = node.y + node.radius + 3;
                const box = [node.x - width, top, node.x + width, top + textSize * 1.15];
                const hasRoom = lit && !taken.some((other) => box[0] < other[2] && box[2] > other[0] && box[1] < other[3] && box[3] > other[1]);

                if (hasRoom) {
                    taken.push(box);
                }
                node.element.classList.remove('is-absent');
                node.element.classList.toggle('is-faded', !lit);
                node.element.classList.toggle('is-chosen', person.id === this.chosenId);
                node.element.classList.toggle('has-no-room', !hasRoom);
                node.element.setAttribute('tabindex', 0);
                node.element.setAttribute('aria-pressed', person.id === this.chosenId);
                node.element.setAttribute('aria-label', [person.name, score?.score, graph.bands[band].label].filter((part) => part !== undefined).join(', '));
                node.element.style.transform = `translate(${node.x}px, ${node.y}px)`;
                node.dot.setAttribute('r', node.radius);
                node.dot.style.fill = `var(--closeness-${band})`;
                node.estimate.setAttribute('r', score === null || score.estimate ? node.radius + 3.5 : 0);
                node.label.setAttribute('y', node.radius + textSize);
                node.label.setAttribute('font-size', textSize);
            });
        },
    };
};
