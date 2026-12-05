// Soccer Predictor — frontend logic. Plain JS, no build step, talks to api.php.

const API = 'api.php';

// ---------- Tabs ----------
const tabButtons = document.querySelectorAll('.tab-btn');
const panels = document.querySelectorAll('.tab-panel');

function activateTab(name) {
  tabButtons.forEach((btn) => {
    const active = btn.dataset.tab === name;
    btn.classList.toggle('bg-pitch', active);
    btn.classList.toggle('text-white', active);
    btn.classList.toggle('text-slate-600', !active);
    btn.classList.toggle('hover:bg-slate-100', !active);
  });
  panels.forEach((p) => p.classList.toggle('hidden', p.id !== `panel-${name}`));
  if (history.replaceState) {
    history.replaceState(null, '', `#${name}`);
  }
}
tabButtons.forEach((btn) => btn.addEventListener('click', () => activateTab(btn.dataset.tab)));

const urlHash = window.location.hash.replace('#', '');
const urlParams = new URLSearchParams(window.location.search);
const initialTab = ['predict', 'fixtures', 'history', 'h2h', 'teams'].includes(urlHash)
  ? urlHash
  : (urlParams.get('tab') || 'predict');

activateTab(initialTab);

window.addEventListener('hashchange', () => {
  const hash = window.location.hash.replace('#', '');
  if (['predict', 'fixtures', 'history', 'h2h', 'teams'].includes(hash)) {
    activateTab(hash);
  } else if (hash === 'accuracy') {
    showAbout();
  }
});


// ---------- About modal ----------
function showAbout() {
  document.getElementById('aboutModal').classList.remove('hidden');
  document.getElementById('aboutModal').classList.add('flex');
  loadBacktest();
}
function hideAbout() {
  document.getElementById('aboutModal').classList.add('hidden');
  document.getElementById('aboutModal').classList.remove('flex');
}
document.getElementById('aboutBtn').addEventListener('click', showAbout);
document.getElementById('aboutModal').addEventListener('click', (e) => {
  if (e.target.id === 'aboutModal') hideAbout();
});

let backtestLoaded = false;
async function loadBacktest() {
  if (backtestLoaded) return;
  try {
    const res = await fetch(`${API}?action=backtest`);
    const json = await res.json();
    const el = document.getElementById('aboutMetrics');
    if (!json.ok) {
      el.textContent = 'Could not load backtest results.';
      return;
    }
    const m = json.data;
    el.innerHTML = `
      Test matches evaluated:        ${m.n_test_matches}<br>
      Elo blend / Dixon-Coles rho:   ${(m.elo_weight_used * 100).toFixed(0)}% / ${m.dixon_coles_rho_used}<br>
      Model accuracy:                 <strong>${(m.model_accuracy * 100).toFixed(1)}%</strong><br>
      Always-pick-home baseline:      ${(m.baseline_always_predict_home_win_accuracy * 100).toFixed(1)}%<br>
      Model Brier score:              ${m.model_brier_score.toFixed(3)} <span class="text-slate-400">(0=perfect, 0.667=useless)</span><br>
      Model log loss:                 ${m.model_log_loss.toFixed(3)}<br>
      League-rate baseline Brier:     ${m.baseline_brier_score.toFixed(3)}<br>
      League-rate baseline log loss:  ${m.baseline_log_loss.toFixed(3)}
    `;
    backtestLoaded = true;
  } catch (e) {
    document.getElementById('aboutMetrics').textContent = 'Could not reach the server.';
  }
}
loadBacktest();

// ---------- Team autocomplete ----------
const teamListEl = document.getElementById('teamList');
async function loadAllTeamsIntoDatalist() {
  try {
    const res = await fetch(`${API}?action=teams`);
    const json = await res.json();
    if (!json.ok) return;
    teamListEl.innerHTML = json.data.map((n) => `<option value="${escapeHtml(n)}">`).join('');
  } catch (e) { /* non-fatal */ }
}
loadAllTeamsIntoDatalist();

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[c]));
}

// ---------- Shared helpers ----------
function pct(x) { return `${(x * 100).toFixed(1)}%`; }

function probBar(label, value, colorClass) {
  return `
    <div class="mb-2">
      <div class="flex justify-between text-sm mb-1">
        <span class="text-slate-600">${escapeHtml(label)}</span>
        <span class="font-semibold">${pct(value)}</span>
      </div>
      <div class="w-full h-2.5 rounded-full prob-bar-track overflow-hidden">
        <div class="h-full rounded-full prob-bar-fill ${colorClass}" style="width:${(value * 100).toFixed(1)}%"></div>
      </div>
    </div>`;
}

function loadingCard(message) {
  return `<div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 text-slate-500 text-sm flex items-center gap-2">
    <svg class="animate-spin h-4 w-4 text-pitch" viewBox="0 0 24 24" fill="none">
      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
    </svg>
    ${escapeHtml(message)}
  </div>`;
}

function errorCard(message) {
  return `<div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl p-5 text-sm">
    <strong>Couldn't do that:</strong> ${escapeHtml(message)}
  </div>`;
}

async function apiGet(params) {
  const qs = new URLSearchParams(params).toString();
  const res = await fetch(`${API}?${qs}`);
  const json = await res.json();
  if (!json.ok) throw new Error(json.error || 'Unknown error');
  return json.data;
}

// ---------- Predict ----------
const predictForm = document.getElementById('predictForm');
const predictResult = document.getElementById('predictResult');

predictForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  const home = predictForm.home.value.trim();
  const away = predictForm.away.value.trim();
  predictResult.innerHTML = loadingCard('Crunching Elo ratings and goal models…');
  try {
    const p = await apiGet({ action: 'predict', home, away });
    renderPrediction(p);
  } catch (err) {
    predictResult.innerHTML = errorCard(err.message);
  }
});

function renderPrediction(p) {
  const labels = {
    home_win: `${p.home_team} win`,
    draw: 'Draw',
    away_win: `${p.away_team} win`,
  };
  const colors = { home_win: 'bg-pitch', draw: 'bg-amber-400', away_win: 'bg-sky-500' };
  const [msHome, msAway] = p.most_likely_scoreline;

  predictResult.innerHTML = `
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
      <div class="flex items-center justify-between mb-4">
        <h3 class="font-semibold text-lg">${escapeHtml(p.home_team)} <span class="text-slate-400 font-normal">vs</span> ${escapeHtml(p.away_team)}</h3>
        <span class="text-xs bg-slate-100 text-slate-500 rounded-full px-3 py-1">Elo: ${p.elo_ratings[p.home_team]} vs ${p.elo_ratings[p.away_team]}</span>
      </div>

      <div class="grid md:grid-cols-2 gap-6">
        <div>
          <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-400 mb-3">Model consensus</h4>
          ${probBar(labels.home_win, p.blended_probs.home_win, colors.home_win)}
          ${probBar(labels.draw, p.blended_probs.draw, colors.draw)}
          ${probBar(labels.away_win, p.blended_probs.away_win, colors.away_win)}
          <p class="text-xs text-slate-400 mt-3">Blend of an Elo win/draw/loss model and a Poisson goal model — a genuine probability split, not a certainty.</p>
        </div>

        <div class="bg-slate-50 rounded-xl p-4">
          <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-400 mb-3">Scoreline outlook</h4>
          <div class="text-center mb-3">
            <div class="text-3xl font-bold text-ink">${msHome} - ${msAway}</div>
            <div class="text-xs text-slate-500">Most likely exact score — only ${pct(p.most_likely_scoreline_prob)} likely on its own</div>
          </div>
          <div class="grid grid-cols-2 gap-3 text-sm">
            <div class="bg-white rounded-lg p-3 text-center border border-slate-200">
              <div class="text-slate-400 text-xs mb-0.5">Expected goals</div>
              <div class="font-semibold">${p.expected_goals.home} - ${p.expected_goals.away}</div>
            </div>
            <div class="bg-white rounded-lg p-3 text-center border border-slate-200">
              <div class="text-slate-400 text-xs mb-0.5">Both teams to score</div>
              <div class="font-semibold">${pct(p.btts_yes_prob)}</div>
            </div>
            <div class="bg-white rounded-lg p-3 text-center border border-slate-200 col-span-2">
              <div class="text-slate-400 text-xs mb-0.5">Over 2.5 total goals</div>
              <div class="font-semibold">${pct(p.over_2_5_goals_prob)}</div>
            </div>
          </div>
        </div>
      </div>

      <div class="mt-4 pt-4 border-t border-slate-100 text-sm text-slate-600">
        Favorite: <strong>${escapeHtml(labels[p.favorite])}</strong> at ${pct(p.favorite_prob)} —
        treat this as a real probability, not a guarantee.
        <button class="text-pitch underline ml-1" onclick="showAbout()">See the model's honest track record</button>.
      </div>
    </div>`;
}

// ---------- History ----------
const historyForm = document.getElementById('historyForm');
const historyResult = document.getElementById('historyResult');

historyForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  const team = historyForm.team.value.trim();
  const last = historyForm.last.value || 10;
  historyResult.innerHTML = loadingCard('Pulling match history…');
  try {
    const h = await apiGet({ action: 'history', team, last });
    let upcoming = [];
    try {
      upcoming = await apiGet({ action: 'fixtures', team: h.team, limit: 8 });
    } catch (_) { /* non-fatal */ }
    renderHistory(h, upcoming);
  } catch (err) {
    historyResult.innerHTML = errorCard(err.message);
  }
});

function resultBadge(result) {
  const map = { W: 'bg-pitch text-white', D: 'bg-amber-400 text-white', L: 'bg-red-400 text-white' };
  return `<span class="inline-flex items-center justify-center w-6 h-6 rounded text-xs font-bold ${map[result]}">${result}</span>`;
}

function renderHistory(h, upcoming = []) {
  const r = h.record;
  const g = h.goals;
  const formBadges = h.recent_form_string.split('').map(resultBadge).join(' ');
  const latestDate = h.recent_form.length ? h.recent_form[0].date : null;
  const rows = h.recent_form.map((m) => `
    <tr class="border-b border-slate-100 last:border-0">
      <td class="py-2 pr-3 text-slate-500 whitespace-nowrap">${m.date}</td>
      <td class="py-2 pr-3">${m.venue} <button type="button" class="hist-team-link font-semibold hover:text-pitch hover:underline text-left" data-team="${escapeHtml(m.opponent)}">${escapeHtml(m.opponent)}</button></td>
      <td class="py-2 pr-3 font-mono">${m.score}</td>
      <td class="py-2 pr-3">${resultBadge(m.result)}</td>
      <td class="py-2 text-slate-400 whitespace-nowrap">${escapeHtml(m.league)} ${m.season}</td>
    </tr>`).join('');

  const upcomingRows = upcoming.map((uf) => `
    <tr class="border-b border-slate-100 last:border-0">
      <td class="py-2 pr-3 text-slate-500 whitespace-nowrap">${escapeHtml(uf.match_date)} ${uf.match_time ? `<span class="text-[11px] text-slate-400">${escapeHtml(uf.match_time)}</span>` : ''}</td>
      <td class="py-2 pr-3"><strong>${escapeHtml(uf.home_team)}</strong> <span class="text-slate-400 text-xs">vs</span> <strong>${escapeHtml(uf.away_team)}</strong></td>
      <td class="py-2 pr-3 text-slate-400 text-xs whitespace-nowrap">${escapeHtml(uf.league_name)}</td>
      <td class="py-2 text-right">
        <button type="button" class="spa-hist-predict bg-pitch hover:bg-pitch-dark text-white text-xs font-semibold px-2.5 py-1 rounded-md transition"
          data-home="${escapeHtml(uf.home_team)}" data-away="${escapeHtml(uf.away_team)}"
          data-date="${escapeHtml(uf.match_date)}" data-time="${escapeHtml(uf.match_time || '')}"
          data-league="${escapeHtml(uf.league_name)}" data-round="${escapeHtml(uf.round_name || '')}">🔮 Predict</button>
      </td>
    </tr>`).join('');

  historyResult.innerHTML = `
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
      <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <div>
          <h3 class="font-semibold text-lg">${escapeHtml(h.team)}</h3>
          ${latestDate ? `<p class="text-xs text-slate-400">Latest match on record: ${escapeHtml(latestDate)}</p>` : ''}
        </div>
        <span class="text-xs bg-slate-100 text-slate-500 rounded-full px-3 py-1">${h.total_matches} matches on record</span>
      </div>

      <div class="grid grid-cols-3 gap-3 mb-4">
        <div class="bg-slate-50 rounded-xl p-3 text-center">
          <div class="text-2xl font-bold text-pitch">${r.wins}</div>
          <div class="text-xs text-slate-400">Wins</div>
        </div>
        <div class="bg-slate-50 rounded-xl p-3 text-center">
          <div class="text-2xl font-bold text-amber-500">${r.draws}</div>
          <div class="text-xs text-slate-400">Draws</div>
        </div>
        <div class="bg-slate-50 rounded-xl p-3 text-center">
          <div class="text-2xl font-bold text-red-400">${r.losses}</div>
          <div class="text-xs text-slate-400">Losses</div>
        </div>
      </div>

      <div class="flex items-center justify-between text-sm mb-4 flex-wrap gap-2">
        <span class="text-slate-500">Goals: <strong class="text-ink">${g.for}</strong> for, <strong class="text-ink">${g.against}</strong> against
          (<span class="${g.difference >= 0 ? 'text-pitch' : 'text-red-500'} font-semibold">${g.difference >= 0 ? '+' : ''}${g.difference}</span>)</span>
        <span class="text-slate-500">Form: ${formBadges || '<span class="text-slate-300">n/a</span>'}</span>
      </div>

      <table class="w-full text-sm">
        <thead>
          <tr class="text-left text-xs text-slate-400 border-b border-slate-200">
            <th class="py-1.5 font-medium">Date</th>
            <th class="py-1.5 font-medium">Opponent</th>
            <th class="py-1.5 font-medium">Score</th>
            <th class="py-1.5 font-medium">Result</th>
            <th class="py-1.5 font-medium">Competition</th>
          </tr>
        </thead>
        <tbody>${rows}</tbody>
      </table>

      ${upcoming.length ? `
        <div class="mt-6 pt-4 border-t border-slate-100">
          <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-400 mb-2">Upcoming fixtures (next ${upcoming.length})</h4>
          <table class="w-full text-sm">
            <tbody>${upcomingRows}</tbody>
          </table>
        </div>
      ` : ''}
    </div>`;

  historyResult.querySelectorAll('.hist-team-link').forEach((btn) => {
    btn.addEventListener('click', () => {
      historyForm.team.value = btn.dataset.team;
      historyForm.requestSubmit();
    });
  });
  historyResult.querySelectorAll('.spa-hist-predict').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (typeof window.openPredictionModal === 'function') {
        window.openPredictionModal(btn.dataset.home, btn.dataset.away, {
          date: btn.dataset.date, time: btn.dataset.time,
          league: btn.dataset.league, round: btn.dataset.round,
        });
      }
    });
  });
}

// ---------- Head-to-head ----------
const h2hForm = document.getElementById('h2hForm');
const h2hResult = document.getElementById('h2hResult');

h2hForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  const team_a = h2hForm.team_a.value.trim();
  const team_b = h2hForm.team_b.value.trim();
  const last = h2hForm.last.value || 10;
  h2hResult.innerHTML = loadingCard('Comparing head-to-head record…');
  try {
    const h = await apiGet({ action: 'h2h', team_a, team_b, last });
    renderH2H(h);
  } catch (err) {
    h2hResult.innerHTML = errorCard(err.message);
  }
});

function renderH2H(h) {
  const w = h.wins;
  const total = h.total_meetings || 1;
  const aPct = (w[h.team_a] / total) * 100;
  const dPct = (w.draws / total) * 100;
  const bPct = (w[h.team_b] / total) * 100;

  const rows = h.recent_meetings.map((m) => `
    <tr class="border-b border-slate-100 last:border-0">
      <td class="py-2 pr-3 text-slate-500 whitespace-nowrap">${m.date}</td>
      <td class="py-2 pr-3"><strong>${escapeHtml(m.home)}</strong> <span class="font-mono">${m.score}</span> ${escapeHtml(m.away)}</td>
      <td class="py-2 text-slate-400 whitespace-nowrap">${escapeHtml(m.league)} ${m.season}</td>
    </tr>`).join('');

  h2hResult.innerHTML = `
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
      <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <h3 class="font-semibold text-lg">${escapeHtml(h.team_a)} <span class="text-slate-400 font-normal">vs</span> ${escapeHtml(h.team_b)}</h3>
        <span class="text-xs bg-slate-100 text-slate-500 rounded-full px-3 py-1">${h.total_meetings} meetings on record</span>
      </div>

      <div class="flex justify-between text-sm mb-1 font-medium">
        <span>${escapeHtml(h.team_a)}: ${w[h.team_a]}</span>
        <span>Draws: ${w.draws}</span>
        <span>${escapeHtml(h.team_b)}: ${w[h.team_b]}</span>
      </div>
      <div class="w-full h-3 rounded-full overflow-hidden flex mb-5">
        <div class="bg-pitch h-full" style="width:${aPct}%"></div>
        <div class="bg-amber-400 h-full" style="width:${dPct}%"></div>
        <div class="bg-sky-500 h-full" style="width:${bPct}%"></div>
      </div>

      <table class="w-full text-sm">
        <thead>
          <tr class="text-left text-xs text-slate-400 border-b border-slate-200">
            <th class="py-1.5 font-medium">Date</th>
            <th class="py-1.5 font-medium">Result</th>
            <th class="py-1.5 font-medium">Competition</th>
          </tr>
        </thead>
        <tbody>${rows}</tbody>
      </table>
    </div>`;
}

// ---------- Teams browser ----------
const leagueFiltersEl = document.getElementById('leagueFilters');
const teamsGridEl = document.getElementById('teamsGrid');
let currentLeague = null;

async function initTeamsPanel() {
  try {
    const leagues = await apiGet({ action: 'leagues' });
    leagueFiltersEl.innerHTML = ['<button data-league="" class="league-chip">All leagues</button>']
      .concat(leagues.map((l) => `<button data-league="${l.league_code}" class="league-chip">${escapeHtml(l.league_name)}</button>`))
      .join('');
    styleLeagueChips();
    leagueFiltersEl.querySelectorAll('.league-chip').forEach((btn) => {
      btn.addEventListener('click', () => {
        currentLeague = btn.dataset.league || null;
        styleLeagueChips();
        loadTeamsGrid();
      });
    });
    loadTeamsGrid();
  } catch (err) {
    teamsGridEl.innerHTML = errorCard(err.message);
  }
}

function styleLeagueChips() {
  leagueFiltersEl.querySelectorAll('.league-chip').forEach((btn) => {
    const active = (btn.dataset.league || null) === currentLeague;
    btn.className = `league-chip text-xs rounded-full px-3 py-1.5 border transition ${
      active ? 'bg-pitch text-white border-pitch' : 'bg-white text-slate-600 border-slate-300 hover:border-pitch'
    }`;
  });
}

async function loadTeamsGrid() {
  teamsGridEl.innerHTML = loadingCard('Loading teams…');
  try {
    const params = { action: 'teams' };
    if (currentLeague) params.league = currentLeague;
    const teams = await apiGet(params);
    teamsGridEl.innerHTML = teams.map((t) => `
      <button class="team-chip text-left text-sm bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-lg px-3 py-2 truncate" title="${escapeHtml(t)}">
        ${escapeHtml(t)}
      </button>`).join('');
    teamsGridEl.querySelectorAll('.team-chip').forEach((btn, i) => {
      btn.addEventListener('click', () => {
        activateTab('history');
        historyForm.team.value = teams[i];
        historyForm.requestSubmit();
      });
    });
  } catch (err) {
    teamsGridEl.innerHTML = errorCard(err.message);
  }
}

initTeamsPanel();

// Check if prefill parameters exist in the URL
if (urlParams.has('home') && urlParams.has('away')) {
  activateTab('predict');
  predictForm.home.value = urlParams.get('home');
  predictForm.away.value = urlParams.get('away');
  predictForm.requestSubmit();
} else if (urlParams.has('team')) {
  activateTab('history');
  historyForm.team.value = urlParams.get('team');
  if (urlParams.has('last')) historyForm.last.value = urlParams.get('last');
  historyForm.requestSubmit();
} else if (urlParams.has('team_a') && urlParams.has('team_b')) {
  activateTab('h2h');
  h2hForm.team_a.value = urlParams.get('team_a');
  h2hForm.team_b.value = urlParams.get('team_b');
  if (urlParams.has('last')) h2hForm.last.value = urlParams.get('last');
  h2hForm.requestSubmit();
}

// ---------- Upcoming Fixtures Tab ----------
const fixtureLeagueFiltersEl = document.getElementById('fixtureLeagueFilters');
const spaFixtureSearchEl = document.getElementById('spaFixtureSearch');
const fixturesListWrapEl = document.getElementById('fixturesListWrap');
let allSpaFixtures = [];
let selectedSpaLeague = '';

async function initFixturesTab() {
  if (!fixturesListWrapEl) return;
  fixturesListWrapEl.innerHTML = loadingCard('Loading upcoming fixtures…');
  try {
    const [leagues, fixtures] = await Promise.all([
      apiGet({ action: 'leagues' }),
      apiGet({ action: 'fixtures', limit: 2000 }),
    ]);
    allSpaFixtures = fixtures;
    if (fixtureLeagueFiltersEl) {
      fixtureLeagueFiltersEl.innerHTML = ['<button data-league="" class="fix-league-chip">All Leagues</button>']
        .concat(leagues.map((l) => `<button data-league="${l.league_code}" class="fix-league-chip">${escapeHtml(l.league_name)}</button>`))
        .join('');
      styleFixChips();
      fixtureLeagueFiltersEl.querySelectorAll('.fix-league-chip').forEach((btn) => {
        btn.addEventListener('click', () => {
          selectedSpaLeague = btn.dataset.league || '';
          styleFixChips();
          renderSpaFixtures();
        });
      });
    }
    renderSpaFixtures();
  } catch (err) {
    fixturesListWrapEl.innerHTML = errorCard(err.message);
  }
}

function styleFixChips() {
  if (!fixtureLeagueFiltersEl) return;
  fixtureLeagueFiltersEl.querySelectorAll('.fix-league-chip').forEach((btn) => {
    const active = (btn.dataset.league || '') === selectedSpaLeague;
    btn.className = `fix-league-chip text-xs rounded-full px-3 py-1.5 border transition ${
      active ? 'bg-pitch text-white border-pitch' : 'bg-white text-slate-600 border-slate-300 hover:border-pitch'
    }`;
  });
}

function renderSpaFixtures() {
  if (!fixturesListWrapEl) return;
  const q = (spaFixtureSearchEl?.value || '').trim().toLowerCase();
  const filtered = allSpaFixtures.filter((f) => {
    if (selectedSpaLeague && f.league_code !== selectedSpaLeague) return false;
    if (!q) return true;
    const blob = `${f.home_team} ${f.away_team} ${f.league_name} ${f.round_name} ${f.match_date}`.toLowerCase();
    return blob.includes(q);
  });

  if (!filtered.length) {
    fixturesListWrapEl.innerHTML = '<div class="text-sm text-slate-500 py-6 text-center">No upcoming fixtures match your filter.</div>';
    return;
  }

  const rowsHtml = filtered.map((f) => `
    <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/70">
      <td class="py-2.5 pr-3 whitespace-nowrap text-xs text-slate-600">
        <div class="font-semibold text-slate-800">${escapeHtml(f.match_date)}</div>
        ${f.match_time ? `<div class="text-[11px] text-slate-400 font-mono">${escapeHtml(f.match_time)}</div>` : ''}
      </td>
      <td class="py-2.5 pr-3 text-xs text-slate-500">
        <div class="font-medium text-slate-700">${escapeHtml(f.league_name)}</div>
        ${f.round_name ? `<div class="text-[11px] text-slate-400">${escapeHtml(f.round_name)}</div>` : ''}
      </td>
      <td class="py-2.5 pr-3 text-sm">
        <strong>${escapeHtml(f.home_team)}</strong> <span class="text-slate-400 text-xs">vs</span> <strong>${escapeHtml(f.away_team)}</strong>
      </td>
      <td class="py-2.5 text-right whitespace-nowrap">
        <button type="button"
          class="spa-predict-btn bg-pitch hover:bg-pitch-dark text-white text-xs font-semibold px-3 py-1.5 rounded-lg transition"
          data-home="${escapeHtml(f.home_team)}"
          data-away="${escapeHtml(f.away_team)}"
          data-date="${escapeHtml(f.match_date)}"
          data-time="${escapeHtml(f.match_time || '')}"
          data-league="${escapeHtml(f.league_name)}"
          data-round="${escapeHtml(f.round_name || '')}">🔮 Predict</button>
      </td>
    </tr>`).join('');

  fixturesListWrapEl.innerHTML = `
    <div class="text-xs text-slate-400 mb-2">Showing ${filtered.length.toLocaleString()} upcoming fixtures</div>
    <div class="overflow-x-auto max-h-[600px] overflow-y-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="text-left text-xs text-slate-400 border-b border-slate-200 sticky top-0 bg-white">
            <th class="py-2 pr-3 font-medium">Date</th>
            <th class="py-2 pr-3 font-medium">Competition</th>
            <th class="py-2 pr-3 font-medium">Fixture</th>
            <th class="py-2 text-right font-medium">Prediction</th>
          </tr>
        </thead>
        <tbody>${rowsHtml}</tbody>
      </table>
    </div>`;
}

if (spaFixtureSearchEl) {
  spaFixtureSearchEl.addEventListener('input', renderSpaFixtures);
}
if (fixturesListWrapEl) {
  fixturesListWrapEl.addEventListener('click', (e) => {
    const btn = e.target.closest('.spa-predict-btn');
    if (!btn || typeof window.openPredictionModal !== 'function') return;
    window.openPredictionModal(btn.dataset.home, btn.dataset.away, {
      date: btn.dataset.date,
      time: btn.dataset.time,
      league: btn.dataset.league,
      round: btn.dataset.round,
    });
  });
}

initFixturesTab();

