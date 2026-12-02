/**
 * Shared Prediction Pop-Up Modal for Soccer Predictor.
 * Works on root portal (/index.php) and any /public/*.php or /public/index.html page.
 */
(function () {
  function detectBase() {
    if (window.SP_API_BASE) {
      return {
        api: window.SP_API_BASE,
        pub: window.SP_PUBLIC_PREFIX ?? '',
      };
    }
    const inPublic = window.location.pathname.includes('/public/');
    return {
      api: inPublic ? 'api.php' : 'public/api.php',
      pub: inPublic ? '' : 'public/',
    };
  }

  function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, (c) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;',
    }[c]));
  }

  function pct(x) {
    return (Number(x) * 100).toFixed(1) + '%';
  }

  function ensureModalElement() {
    let modal = document.getElementById('spPredictionModal');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'spPredictionModal';
    modal.className = 'fixed inset-0 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center p-4 z-50';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.innerHTML = `
      <div id="spPredictionDialog" class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <div class="sticky top-0 bg-white/95 backdrop-blur border-b border-slate-100 px-6 py-4 flex items-center justify-between gap-4 rounded-t-2xl z-10">
          <div>
            <div id="spModalMeta" class="text-[11px] font-bold uppercase tracking-wider text-pitch">Match Prediction</div>
            <h3 id="spModalTitle" class="text-lg sm:text-xl font-extrabold text-slate-900 m-0">Loading...</h3>
          </div>
          <button type="button" id="spModalCloseBtn" aria-label="Close prediction popup"
            class="w-9 h-9 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 hover:text-slate-900 flex items-center justify-center text-xl leading-none transition">&times;</button>
        </div>
        <div id="spModalBody" class="p-6"></div>
      </div>
    `;
    document.body.appendChild(modal);

    modal.addEventListener('click', (e) => {
      if (e.target === modal) window.closePredictionModal();
    });
    document.getElementById('spModalCloseBtn').addEventListener('click', window.closePredictionModal);
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
        window.closePredictionModal();
      }
    });

    return modal;
  }

  window.closePredictionModal = function () {
    const modal = document.getElementById('spPredictionModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = '';
  };

  function probBar(label, value, colorClass, textClass) {
    const widthPct = Math.max(0, Math.min(100, Number(value) * 100)).toFixed(1);
    return `
      <div>
        <div class="flex justify-between text-xs sm:text-sm mb-1 font-medium">
          <span class="text-slate-700">${escapeHtml(label)}</span>
          <span class="font-bold ${textClass}">${pct(value)}</span>
        </div>
        <div class="w-full h-2.5 rounded-full bg-slate-200 overflow-hidden">
          <div class="h-full rounded-full ${colorClass}" style="width:${widthPct}%"></div>
        </div>
      </div>
    `;
  }

  window.openPredictionModal = async function (homeTeam, awayTeam, meta = {}) {
    const modal = ensureModalElement();
    const base = detectBase();
    const api = meta.apiBase || base.api;
    const pub = meta.publicPrefix !== undefined ? meta.publicPrefix : base.pub;

    const metaParts = [];
    if (meta.league) metaParts.push(meta.league);
    if (meta.round) metaParts.push(meta.round);
    if (meta.date) metaParts.push(meta.time ? `${meta.date} • ${meta.time}` : meta.date);

    document.getElementById('spModalMeta').textContent = metaParts.length ? metaParts.join(' • ') : 'Live Dual-Engine Prediction';
    document.getElementById('spModalTitle').textContent = `${homeTeam} vs ${awayTeam}`;
    document.getElementById('spModalBody').innerHTML = `
      <div class="py-10 text-center text-slate-500 text-sm flex flex-col items-center gap-3">
        <svg class="animate-spin h-7 w-7 text-pitch" viewBox="0 0 24 24" fill="none">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
        </svg>
        <span>Computing Elo ratings and recent goal form...</span>
      </div>
    `;

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';

    try {
      const qs = new URLSearchParams({ action: 'predict', home: homeTeam, away: awayTeam }).toString();
      const res = await fetch(`${api}?${qs}`);
      const json = await res.json();
      if (!json.ok) {
        throw new Error(json.error || 'Prediction failed');
      }

      const p = json.data;
      const [msH, msA] = p.most_likely_scoreline;
      const labels = {
        home_win: `${p.home_team} win`,
        draw: 'Draw',
        away_win: `${p.away_team} win`,
      };

      const hEnc = encodeURIComponent(p.home_team);
      const aEnc = encodeURIComponent(p.away_team);

      document.getElementById('spModalTitle').textContent = `${p.home_team} vs ${p.away_team}`;
      document.getElementById('spModalBody').innerHTML = `
        <div class="space-y-5">
          <!-- Elo Rating Strip -->
          <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-xs">
            <div>
              <span class="font-bold text-slate-800">${escapeHtml(p.home_team)}:</span>
              <span class="font-mono text-pitch font-bold">${p.elo_ratings[p.home_team]} Elo</span>
              <span class="text-slate-400">(${p.elo_matches_played[p.home_team]} matches)</span>
            </div>
            <div class="text-slate-300 font-bold">VS</div>
            <div>
              <span class="font-bold text-slate-800">${escapeHtml(p.away_team)}:</span>
              <span class="font-mono text-sky-700 font-bold">${p.elo_ratings[p.away_team]} Elo</span>
              <span class="text-slate-400">(${p.elo_matches_played[p.away_team]} matches)</span>
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-5">
            <!-- Blended 1X2 Probabilities -->
            <div class="space-y-3.5">
              <div class="flex items-center justify-between">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 m-0">Blended 1X2 Odds</h4>
                <span class="text-[11px] font-bold bg-green-100 text-green-800 px-2.5 py-0.5 rounded-full border border-green-200">
                  Favorite: ${escapeHtml(labels[p.favorite])} (${pct(p.favorite_prob)})
                </span>
              </div>
              ${probBar(labels.home_win, p.blended_probs.home_win, 'bg-pitch', 'text-pitch')}
              ${probBar('Draw', p.blended_probs.draw, 'bg-amber-400', 'text-amber-600')}
              ${probBar(labels.away_win, p.blended_probs.away_win, 'bg-sky-500', 'text-sky-600')}

              <!-- Component Breakdown -->
              <div class="pt-2 border-t border-slate-100 grid grid-cols-2 gap-2 text-[11px] text-slate-500">
                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                  <div class="font-bold text-slate-700 mb-0.5">Elo Model</div>
                  <div>${pct(p.elo_probs.home_win)} / ${pct(p.elo_probs.draw)} / ${pct(p.elo_probs.away_win)}</div>
                </div>
                <div class="bg-slate-50 rounded-lg p-2 border border-slate-100">
                  <div class="font-bold text-slate-700 mb-0.5">Poisson Model</div>
                  <div>${pct(p.poisson_probs.home_win)} / ${pct(p.poisson_probs.draw)} / ${pct(p.poisson_probs.away_win)}</div>
                </div>
              </div>
            </div>

            <!-- Scoreline & Goal Outlook -->
            <div class="bg-slate-50 rounded-xl p-4 border border-slate-200 flex flex-col justify-between space-y-3">
              <div>
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2 m-0">Scoreline & Goal Outlook</h4>
                <div class="text-center py-2">
                  <div class="text-4xl font-extrabold text-slate-900 tracking-tight">${msH} - ${msA}</div>
                  <div class="text-xs text-slate-500 mt-1">
                    Most likely exact score (<strong>${pct(p.most_likely_scoreline_prob)}</strong> chance)
                  </div>
                </div>
              </div>
              <div class="grid grid-cols-2 gap-2.5 text-xs">
                <div class="bg-white rounded-lg p-2.5 text-center border border-slate-200">
                  <div class="text-slate-400 mb-0.5">Expected Goals</div>
                  <div class="font-bold text-slate-800 text-sm">${p.expected_goals.home} - ${p.expected_goals.away}</div>
                </div>
                <div class="bg-white rounded-lg p-2.5 text-center border border-slate-200">
                  <div class="text-slate-400 mb-0.5">BTTS (Yes)</div>
                  <div class="font-bold text-slate-800 text-sm">${pct(p.btts_yes_prob)}</div>
                </div>
                <div class="bg-white rounded-lg p-2.5 text-center border border-slate-200 col-span-2">
                  <div class="text-slate-400 mb-0.5">Over 2.5 Total Goals</div>
                  <div class="font-bold text-slate-800 text-sm">${pct(p.over_2_5_goals_prob)}</div>
                </div>
              </div>
            </div>
          </div>

          <!-- Modal Action Footer -->
          <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex flex-wrap items-center gap-3">
              <a href="${pub}history.php?team=${hEnc}" class="text-pitch hover:underline font-semibold">📜 ${escapeHtml(p.home_team)} History</a>
              <span class="text-slate-300">•</span>
              <a href="${pub}history.php?team=${aEnc}" class="text-pitch hover:underline font-semibold">📜 ${escapeHtml(p.away_team)} History</a>
              <span class="text-slate-300">•</span>
              <a href="${pub}h2h.php?team_a=${hEnc}&team_b=${aEnc}" class="text-pitch hover:underline font-semibold">🤝 H2H</a>
            </div>
            <div class="flex items-center gap-2">
              <a href="${pub}predict.php?home=${hEnc}&away=${aEnc}" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold transition">Open Full Page &rarr;</a>
              <button type="button" onclick="closePredictionModal()" class="px-3 py-1.5 rounded-lg bg-pitch hover:bg-pitch-dark text-white font-semibold transition">Close</button>
            </div>
          </div>
        </div>
      `;
    } catch (err) {
      document.getElementById('spModalBody').innerHTML = `
        <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 text-sm space-y-2">
          <div><strong>Couldn't generate prediction:</strong> ${escapeHtml(err.message)}</div>
          <div class="text-xs text-red-600">If one of the clubs is newly promoted without prior matches yet, wait until their first completed match is recorded.</div>
        </div>
      `;
    }
  };
})();
