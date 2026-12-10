/* Landing pública: tema, rolagem, revelação, chat animado, contadores e efeitos de mouse. */
(() => {
    const root = document.documentElement;
    root.classList.add('js');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const finePointer = matchMedia('(hover: hover) and (pointer: fine)').matches;

    /* ---------- tema claro/escuro ---------- */
    const setTheme = (t, save) => {
        root.dataset.bsTheme = t;
        if (save) localStorage.setItem('lp-theme', t);
    };
    document.querySelectorAll('[data-theme-toggle]').forEach(btn => btn.addEventListener('click', () => {
        setTheme(root.dataset.bsTheme === 'dark' ? 'light' : 'dark', true);
    }));
    // no modo automático, acompanha a troca do aparelho enquanto o visitante não escolheu
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', e => {
        if (!localStorage.getItem('lp-theme') && root.dataset.themeDefault === 'auto') setTheme(e.matches ? 'dark' : 'light');
    });

    /* ---------- topo e barra de progresso ---------- */
    const nav = document.querySelector('.lp-nav');
    const bar = document.querySelector('.lp-progress');
    let ticking = false;
    const onScroll = () => {
        const max = document.documentElement.scrollHeight - innerHeight;
        bar && bar.style.setProperty('--p', max > 0 ? (scrollY / max).toFixed(4) : 0);
        nav && nav.classList.toggle('scrolled', scrollY > 12);
        ticking = false;
    };
    addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
    onScroll();

    /* ---------- contadores ---------- */
    const count = el => {
        const target = parseInt(el.dataset.count, 10);
        if (reduced) { el.textContent = target.toLocaleString('pt-BR'); return; }
        const t0 = performance.now(), dur = 1600;
        const step = now => {
            const k = Math.min(1, (now - t0) / dur);
            el.textContent = Math.round(target * (1 - Math.pow(1 - k, 4))).toLocaleString('pt-BR');
            if (k < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    };

    /* ---------- revelar ao rolar ---------- */
    const io = new IntersectionObserver(entries => entries.forEach(e => {
        if (!e.isIntersecting) return;
        e.target.classList.add('in');
        e.target.querySelectorAll('[data-count]').forEach(count);
        io.unobserve(e.target);
    }), { threshold: .15, rootMargin: '0px 0px -40px 0px' });
    document.querySelectorAll('[data-reveal], [data-steps]').forEach((el, i) => {
        // atraso escalonado entre irmãos (cards do bento, itens do hero)
        if (!el.style.getPropertyValue('--d') && el.parentElement) {
            const sibs = [...el.parentElement.children].filter(c => c.hasAttribute('data-reveal'));
            const idx = sibs.indexOf(el);
            if (idx > 0) el.style.setProperty('--d', Math.min(idx, 8) * 70 + 'ms');
        }
        io.observe(el);
    });
    // números fora de blocos revelados (chips do hero)
    const chipIo = new IntersectionObserver(entries => entries.forEach(e => {
        if (e.isIntersecting) { count(e.target); chipIo.unobserve(e.target); }
    }));
    document.querySelectorAll('.lp-chip [data-count]').forEach(el => chipIo.observe(el));

    /* ---------- chat do celular: ofertas chegando ---------- */
    const chat = document.querySelector('[data-chat]');
    if (chat) {
        const templates = [...chat.querySelectorAll('template')];
        const typing = chat.querySelector('.lp-typing');
        const label = document.querySelector('[data-typing-label]');
        let i = 0;
        const push = () => {
            const node = templates[i % templates.length].content.firstElementChild.cloneNode(true);
            chat.insertBefore(node, typing);
            // mantém só as últimas mensagens visíveis
            const msgs = chat.querySelectorAll('.lp-msg');
            if (msgs.length > 3) msgs[0].remove();
            i++;
        };
        if (reduced) {
            push(); push();
        } else {
            push();
            const loop = () => {
                typing.classList.add('on');
                label && (label.textContent = 'enviando oferta…');
                setTimeout(() => {
                    typing.classList.remove('on');
                    label && (label.textContent = 'online');
                    push();
                    setTimeout(loop, 2600);
                }, 1300);
            };
            setTimeout(loop, 1400);
        }
    }

    if (reduced || !finePointer) return;

    /* ---------- holofote nos cards ---------- */
    document.querySelectorAll('[data-spot]').forEach(card => card.addEventListener('pointermove', e => {
        const r = card.getBoundingClientRect();
        card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
        card.style.setProperty('--my', (e.clientY - r.top) + 'px');
    }));

    /* ---------- botões magnéticos ---------- */
    document.querySelectorAll('[data-magnetic]').forEach(btn => {
        btn.addEventListener('pointermove', e => {
            const r = btn.getBoundingClientRect();
            const x = (e.clientX - r.left - r.width / 2) * .18, y = (e.clientY - r.top - r.height / 2) * .3;
            btn.style.transform = `translate(${x}px, ${y}px)`;
        });
        btn.addEventListener('pointerleave', () => { btn.style.transform = ''; });
    });

    /* ---------- inclinação 3D do celular ---------- */
    const stage = document.querySelector('[data-tilt]');
    if (stage) {
        const hero = stage.closest('section');
        hero.addEventListener('pointermove', e => {
            const r = hero.getBoundingClientRect();
            const x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
            stage.style.transform = `perspective(1200px) rotateY(${x * 10}deg) rotateX(${-y * 8}deg)`;
        });
        hero.addEventListener('pointerleave', () => { stage.style.transform = ''; });
    }
})();
