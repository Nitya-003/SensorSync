import React, { useState, useEffect, useRef } from 'react';
import {
  LineChart, Line,
  AreaChart, Area,
  BarChart, Bar,
  XAxis, YAxis, CartesianGrid, Tooltip, Legend,
  ResponsiveContainer
} from 'recharts';
import API_BASE_URL from '../../config';

// ─── Constants ────────────────────────────────────────────────────────────────
const COLORS = ['#3b82f6', '#ef4444', '#f59e0b', '#8b5cf6', '#10b981', '#f97316'];
const MAX_LIVE_POINTS = 15;   // rolling window for real-time charts

// ─── Core multi-series chart renderer ─────────────────────────────────────────
// Uses the EXACT same commonProps / children-array pattern as the working original
// renderChart functions in RealTime.jsx and HistoryReport.jsx.
//
// mergedData  : [{ time, s_1: val, s_2: val, ... }]
// seriesArray : [{ id, name, color }]
// chartType   : 'line' | 'area' | 'bar'
// height      : pixel number
const renderMultiChart = (mergedData, seriesArray, chartType, height = 240) => {
  if (seriesArray.length === 0) {
    return (
      <div style={{
        height, display: 'flex', alignItems: 'center', justifyContent: 'center',
        color: '#9ca3af', fontSize: '13px',
        border: '1px dashed #e5e7eb', borderRadius: '6px'
      }}>
        Select at least one sensor to begin.
      </div>
    );
  }

  if (!mergedData || mergedData.length === 0) {
    return (
      <div style={{
        height, display: 'flex', alignItems: 'center', justifyContent: 'center',
        color: '#9ca3af', fontSize: '13px',
        border: '1px dashed #e5e7eb', borderRadius: '6px'
      }}>
        Waiting for data…
      </div>
    );
  }

  // Build one chart element per sensor
  const seriesEls = seriesArray.map(s => {
    const key = `s_${s.id}`;
    if (chartType === 'bar')
      return <Bar key={key} dataKey={key} name={s.name} fill={s.color} />;
    if (chartType === 'area')
      return <Area key={key} type="monotone" dataKey={key} name={s.name}
        stroke={s.color} fill={s.color} fillOpacity={0.2} connectNulls />;
    return <Line key={key} type="monotone" dataKey={key} name={s.name}
      stroke={s.color} strokeWidth={2} dot={false} connectNulls />;
  });

  // Same pattern as original renderChart: spread commonProps onto the native chart,
  // then render children explicitly so Recharts picks them up correctly.
  const commonProps = {
    data: mergedData,
    children: [
      <CartesianGrid key="grid" strokeDasharray="3 3" stroke="#e5e7eb" />,
      <XAxis key="x" dataKey="time" tick={{ fontSize: 11, fill: '#6b7280' }} />,
      <YAxis key="y" tick={{ fontSize: 11, fill: '#6b7280' }} />,
      <Tooltip key="tip" contentStyle={{ fontSize: '12px' }} />,
      <Legend key="leg" wrapperStyle={{ fontSize: '12px' }} />,
    ]
  };

  // Series elements go FIRST so the common axes/grid/tooltip layer on top
  switch (chartType) {
    case 'bar':
      return (
        <ResponsiveContainer width="100%" height={height}>
          <BarChart {...commonProps}>{seriesEls}{commonProps.children}</BarChart>
        </ResponsiveContainer>
      );
    case 'area':
      return (
        <ResponsiveContainer width="100%" height={height}>
          <AreaChart {...commonProps}>{seriesEls}{commonProps.children}</AreaChart>
        </ResponsiveContainer>
      );
    default:
      return (
        <ResponsiveContainer width="100%" height={height}>
          <LineChart {...commonProps}>{seriesEls}{commonProps.children}</LineChart>
        </ResponsiveContainer>
      );
  }
};

// ─── Merge helpers ────────────────────────────────────────────────────────────

// Real-time: align by exact time string (all sensors polled in the same second)
// seriesObj: { [id]: { id, data: [{time, value}] } }
const mergeByTime = (seriesObj) => {
  const timeSet = new Set();
  Object.values(seriesObj).forEach(s => s.data.forEach(d => timeSet.add(d.time)));
  const times = [...timeSet].sort();
  return times.map(time => {
    const row = { time };
    Object.values(seriesObj).forEach(s => {
      const pt = s.data.find(d => d.time === time);
      row[`s_${s.id}`] = (pt != null) ? pt.value : null;
    });
    return row;
  });
};

// Historical: align by array index (sensors mostly share timestamps; index
// alignment avoids all-null rows from small timestamp offsets).
// seriesArray: [{ id, data: [{time, temperature, humidity}] }]
const mergeByIndex = (seriesArray, metric) => {
  if (!seriesArray || seriesArray.length === 0) return [];
  const longest = seriesArray.reduce((a, b) => b.data.length > a.data.length ? b : a);
  return Array.from({ length: longest.data.length }, (_, i) => {
    const row = { time: longest.data[i]?.time ?? '' };
    seriesArray.forEach(s => {
      row[`s_${s.id}`] = (s.data[i] != null) ? s.data[i][metric] : null;
    });
    return row;
  });
};

// ─── Main component ────────────────────────────────────────────────────────────
const SensorCompare = () => {
  const [sensors, setSensors] = useState([]);
  const [tab, setTab] = useState('realtime');   // 'realtime' | 'history'
  const [fadeIn, setFadeIn] = useState(false);
  const [chartType, setChartType] = useState('line');

  // ── Real-time state ──────────────────────────────────────────────────────────
  // liveData: { [id]: { id, name, color, tempData:[{time,value}], humidData:[{time,value}] } }
  const [liveSelected, setLiveSelected] = useState([]);
  const [liveData, setLiveData] = useState({});
  const [liveStatus, setLiveStatus] = useState({}); // { [id]: {temp, humidity} }
  const liveIntervalRef = useRef(null);
  const liveSelectedRef = useRef([]);  // stable ref so poll closure reads latest selection

  // ── Historical state ─────────────────────────────────────────────────────────
  const [histSelected, setHistSelected] = useState([]);
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  // histSeries: [{ id, name, color, data:[{time, temperature (°C), humidity}] }]
  const [histSeries, setHistSeries] = useState([]);
  const [histLoading, setHistLoading] = useState(false);
  const [histError, setHistError] = useState('');

  // ── Bootstrap ────────────────────────────────────────────────────────────────
  useEffect(() => { setTimeout(() => setFadeIn(true), 100); }, []);

  useEffect(() => {
    const today = new Date().toISOString().split('T')[0];
    setStartDate(today);
    setEndDate(today);
  }, []);

  useEffect(() => {
    fetch(`${API_BASE_URL}/beans/getSensors.php`)
      .then(r => r.json())
      .then(data => { if (Array.isArray(data)) setSensors(data); })
      .catch(() => { });
  }, []);

  // Keep ref in sync so poll closure always reads the latest selection
  useEffect(() => { liveSelectedRef.current = liveSelected; }, [liveSelected]);

  // ── Real-time polling ─────────────────────────────────────────────────────────
  useEffect(() => {
    clearInterval(liveIntervalRef.current);
    if (tab !== 'realtime' || sensors.length === 0) return;

    const poll = async () => {
      const ids = liveSelectedRef.current;
      if (ids.length === 0) return;

      const now = new Date();
      const timeStr = now.toLocaleTimeString('en-US', {
        hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit'
      });

      const results = await Promise.allSettled(
        ids.map(id => {
          const s = sensors.find(s => s.id === id);
          if (!s) return Promise.reject(`Sensor ${id} not found`);
          // rtdbms.php returns temperature_C (already converted from Kelvin)
          return fetch(`${API_BASE_URL}/beans/rtdbms.php?type=${encodeURIComponent(s.type)}&sensor_id=${s.id}`)
            .then(r => r.json())
            .then(data => ({ id, data }));
        })
      );

      // Single atomic setState — avoids partial render issues
      setLiveData(prev => {
        const next = { ...prev };

        // Drop sensors that have been unchecked
        Object.keys(next).forEach(k => {
          if (!ids.includes(Number(k))) delete next[k];
        });

        results.forEach(r => {
          if (r.status !== 'fulfilled') return;
          const { id, data } = r.value;
          const sensor = sensors.find(s => s.id === id);
          const colorIdx = ids.indexOf(id);
          const existing = next[id] ?? {
            id,
            name: sensor?.name ?? `Sensor ${id}`,
            color: COLORS[colorIdx % COLORS.length],
            tempData: [],
            humidData: [],
          };

          // rtdbms.php returns temperature_C (Kelvin already converted server-side)
          const tc = (data?.success && typeof data.temperature_C === 'number')
            ? data.temperature_C : null;
          const hm = (data?.success && typeof data.humidity === 'number')
            ? data.humidity : null;

          next[id] = {
            ...existing,
            tempData: [...existing.tempData, { time: timeStr, value: tc }].slice(-MAX_LIVE_POINTS),
            humidData: [...existing.humidData, { time: timeStr, value: hm }].slice(-MAX_LIVE_POINTS),
          };
        });

        return next;
      });

      // Update current-value display cards
      setLiveStatus(prev => {
        const next = { ...prev };
        results.forEach(r => {
          if (r.status !== 'fulfilled') return;
          const { id, data } = r.value;
          next[id] = {
            temp: (data?.success && typeof data.temperature_C === 'number') ? data.temperature_C : null,
            humidity: (data?.success && typeof data.humidity === 'number') ? data.humidity : null,
          };
        });
        return next;
      });
    };

    poll();
    liveIntervalRef.current = setInterval(poll, 2000);
    return () => clearInterval(liveIntervalRef.current);
  }, [tab, liveSelected, sensors]);

  // ── Historical data load ──────────────────────────────────────────────────────
  const loadHistoricalData = async () => {
    if (histSelected.length === 0) { setHistError('Select at least one sensor.'); return; }
    if (!startDate || !endDate) { setHistError('Select a valid date range.'); return; }
    setHistError('');
    setHistLoading(true);
    setHistSeries([]);

    try {
      const results = await Promise.allSettled(
        histSelected.map(id =>
          fetch(`${API_BASE_URL}/beans/fetch_history_all.php?sensor_id=${id}&start=${startDate}&end=${endDate}`)
            .then(r => r.json())
            .then(json => {
              const raw = Array.isArray(json.parsed) ? json.parsed : [];
              const cleaned = raw
                .filter(d => d.time && d.temperature != null && d.humidity != null)
                .map(d => ({
                  time: d.time,
                  // fetch_history_all.php already converts Kelvin -> Celsius
                  temperature: Math.round(parseFloat(d.temperature) * 100) / 100,
                  humidity: Math.round(parseFloat(d.humidity) * 100) / 100,
                }))
                .sort((a, b) => a.time.localeCompare(b.time));
              return { id, data: cleaned };
            })
        )
      );

      const newSeries = [];
      results.forEach(r => {
        if (r.status !== 'fulfilled') return;
        const { id, data } = r.value;
        const sensor = sensors.find(s => s.id === id);
        const colorIdx = histSelected.indexOf(id);
        newSeries.push({
          id,
          name: sensor?.name ?? `Sensor ${id}`,
          color: COLORS[colorIdx % COLORS.length],
          data,
        });
      });

      if (newSeries.length > 0 && newSeries.every(s => s.data.length === 0)) {
        setHistError('No data found for the selected sensors and date range.');
      }
      setHistSeries(newSeries);
    } catch {
      setHistError('Failed to load data. Please try again.');
    } finally {
      setHistLoading(false);
    }
  };

  // ── Selection helpers ─────────────────────────────────────────────────────────
  const toggleLive = id => setLiveSelected(p => p.includes(id) ? p.filter(x => x !== id) : [...p, id]);
  const toggleHist = id => setHistSelected(p => p.includes(id) ? p.filter(x => x !== id) : [...p, id]);

  // ── Derived chart data ────────────────────────────────────────────────────────
  const liveSeries = Object.values(liveData);

  const liveTempMerged = mergeByTime(
    Object.fromEntries(liveSeries.map(s => [s.id, { id: s.id, data: s.tempData }]))
  );
  const liveHumMerged = mergeByTime(
    Object.fromEntries(liveSeries.map(s => [s.id, { id: s.id, data: s.humidData }]))
  );

  const histTempMerged = mergeByIndex(histSeries, 'temperature');
  const histHumMerged = mergeByIndex(histSeries, 'humidity');

  // ─── Styles ───────────────────────────────────────────────────────────────────
  const S = {
    page: {
      width: '100%', maxWidth: '1200px', margin: '0 auto',
      fontFamily: 'Arial, sans-serif', backgroundColor: '#dae2f7', minHeight: '100vh',
      opacity: fadeIn ? 1 : 0,
      transform: fadeIn ? 'translateY(0)' : 'translateY(20px)',
      transition: 'opacity 0.8s ease, transform 0.8s ease',
    },
    header: { backgroundColor: '#1e3a8a', padding: '20px', textAlign: 'center' },
    headerTitle: { color: 'white', margin: 0, fontSize: '24px', fontWeight: 'bold' },
    headerSub: { color: 'rgba(255,255,255,0.7)', margin: '4px 0 0', fontSize: '13px' },

    tabBar: {
      display: 'flex', margin: '20px 20px 0',
      borderBottom: '2px solid #c7d2fe',
    },
    tabBtn: active => ({
      padding: '10px 28px', border: 'none', cursor: 'pointer',
      fontSize: '14px', fontWeight: active ? '700' : '400',
      backgroundColor: active ? '#1e3a8a' : '#e0e7ff',
      color: active ? 'white' : '#374151',
      borderRadius: '6px 6px 0 0', marginRight: '4px',
      transition: 'all 0.2s',
    }),

    section: {
      margin: '0 20px 20px',
      backgroundColor: 'white',
      borderRadius: '0 8px 8px 8px',
      padding: '20px',
      boxShadow: '0 2px 4px rgba(0,0,0,0.08)',
    },

    hint: { fontSize: '12px', color: '#9ca3af', marginBottom: '10px' },

    sensorRow: {
      display: 'flex', flexWrap: 'wrap', gap: '14px',
      alignItems: 'center', marginBottom: '16px',
    },
    checkLabel: {
      display: 'flex', alignItems: 'center', gap: '6px',
      cursor: 'pointer', fontSize: '14px', color: '#374151', userSelect: 'none',
    },
    dot: color => ({
      width: 13, height: 13, borderRadius: '50%',
      backgroundColor: color, display: 'inline-block', flexShrink: 0,
    }),
    smallBtn: {
      padding: '4px 14px', fontSize: '12px', borderRadius: '4px',
      border: '1px solid #d1d5db', cursor: 'pointer', backgroundColor: '#f9fafb',
    },

    chartTypeRow: { display: 'flex', gap: '8px', alignItems: 'center', marginBottom: '20px' },
    ctBtn: active => ({
      padding: '5px 14px', fontSize: '12px', borderRadius: '4px',
      cursor: 'pointer', border: 'none',
      backgroundColor: active ? '#3b82f6' : '#e5e7eb',
      color: active ? 'white' : '#374151',
      fontWeight: active ? '600' : '400',
    }),

    chartsGrid: { display: 'flex', gap: '20px', flexWrap: 'wrap' },
    chartCard: {
      flex: '1', minWidth: '380px', backgroundColor: '#f8fafc',
      borderRadius: '8px', padding: '16px', border: '1px solid #e5e7eb',
    },
    chartTitle: { fontSize: '15px', fontWeight: '600', color: '#1f2937', margin: '0 0 14px' },

    statusGrid: { display: 'flex', gap: '16px', flexWrap: 'wrap', marginTop: '20px' },
    statusCard: color => ({
      flex: '1', minWidth: '180px', backgroundColor: '#fff',
      borderRadius: '8px', padding: '16px',
      boxShadow: '0 1px 3px rgba(0,0,0,0.08)',
      borderTop: `4px solid ${color}`,
    }),
    statusSensorName: { fontSize: '13px', color: '#6b7280', marginBottom: '8px', fontWeight: '500' },
    statusTemp: { fontSize: '20px', fontWeight: 'bold', color: '#1e3a8a' },
    statusHum: { fontSize: '14px', color: '#6b7280', marginTop: '4px' },

    divider: { height: '1px', backgroundColor: '#e5e7eb', margin: '18px 0' },

    dateRow: {
      display: 'flex', gap: '12px', alignItems: 'center',
      flexWrap: 'wrap', marginBottom: '16px',
    },
    dateLabel: { fontSize: '13px', color: '#374151' },
    dateInput: {
      padding: '8px 12px', border: '1px solid #d1d5db',
      borderRadius: '6px', fontSize: '13px', backgroundColor: 'white',
    },
    loadBtn: disabled => ({
      padding: '8px 24px', backgroundColor: '#1e3a8a', color: 'white',
      border: 'none', borderRadius: '6px', fontSize: '14px',
      fontWeight: '600', cursor: disabled ? 'not-allowed' : 'pointer',
      opacity: disabled ? 0.7 : 1,
    }),
    errorMsg: { color: '#dc2626', fontSize: '13px', marginBottom: '12px' },
    recordCount: { fontSize: '12px', color: '#6b7280', marginBottom: '12px' },
    emptyState: {
      textAlign: 'center', color: '#9ca3af',
      padding: '40px 0', fontSize: '14px',
    },
  };

  // ─── Render ───────────────────────────────────────────────────────────────────
  return (
    <div style={S.page}>

      {/* Header */}
      <div style={S.header}>
        <h1 style={S.headerTitle}>Compare Sensors</h1>
        <p style={S.headerSub}>Overlay multiple sensors on the same chart — real-time or historical</p>
      </div>

      {/* Tab bar */}
      <div style={S.tabBar}>
        <button style={S.tabBtn(tab === 'realtime')} onClick={() => setTab('realtime')}>
          🔴 Real-Time
        </button>
        <button style={S.tabBtn(tab === 'history')} onClick={() => setTab('history')}>
          📅 Historical
        </button>
      </div>

      {/* ═══════════════════════════ REAL-TIME TAB ═══════════════════════════ */}
      {tab === 'realtime' && (
        <div style={S.section}>

          <p style={S.hint}>Tick sensors to overlay their live readings. Charts update every 2 s.</p>

          {/* Sensor selector */}
          <div style={S.sensorRow}>
            {sensors.map((s, i) => (
              <label key={s.id} style={S.checkLabel}>
                <input
                  type="checkbox"
                  checked={liveSelected.includes(s.id)}
                  onChange={() => toggleLive(s.id)}
                />
                <span style={S.dot(COLORS[i % COLORS.length])} />
                {s.name}
              </label>
            ))}
            <button style={S.smallBtn} onClick={() => setLiveSelected(sensors.map(s => s.id))}>All</button>
            <button style={S.smallBtn} onClick={() => { setLiveSelected([]); setLiveData({}); }}>None</button>
          </div>

          {/* Chart type selector */}
          <div style={S.chartTypeRow}>
            <span style={{ fontSize: '13px', color: '#374151' }}>Chart type:</span>
            {['line', 'area', 'bar'].map(t => (
              <button key={t} style={S.ctBtn(chartType === t)} onClick={() => setChartType(t)}>
                {t.charAt(0).toUpperCase() + t.slice(1)}
              </button>
            ))}
          </div>

          {/* Charts */}
          <div style={S.chartsGrid}>
            <div style={S.chartCard}>
              <p style={S.chartTitle}>Temperature Comparison (°C)</p>
              {renderMultiChart(liveTempMerged, liveSeries, chartType, 240)}
            </div>
            <div style={S.chartCard}>
              <p style={S.chartTitle}>Humidity Comparison (%)</p>
              {renderMultiChart(liveHumMerged, liveSeries, chartType, 240)}
            </div>
          </div>

          {/* Current-value cards */}
          {liveSelected.length > 0 && (
            <>
              <div style={S.divider} />
              <div style={{ fontSize: '14px', fontWeight: '600', color: '#374151', marginBottom: '10px' }}>
                Current Readings
              </div>
              <div style={S.statusGrid}>
                {liveSelected.map((id, i) => {
                  const s = sensors.find(s => s.id === id);
                  const status = liveStatus[id];
                  return (
                    <div key={id} style={S.statusCard(COLORS[i % COLORS.length])}>
                      <div style={S.statusSensorName}>{s?.name ?? `Sensor ${id}`}</div>
                      <div style={S.statusTemp}>
                        {status?.temp != null ? `${status.temp} °C` : '—'}
                      </div>
                      <div style={S.statusHum}>
                        {status?.humidity != null ? `${status.humidity} % RH` : '—'}
                      </div>
                    </div>
                  );
                })}
              </div>
            </>
          )}
        </div>
      )}

      {/* ═══════════════════════════ HISTORICAL TAB ═══════════════════════════ */}
      {tab === 'history' && (
        <div style={S.section}>

          {/* Date range picker */}
          <div style={S.dateRow}>
            <span style={S.dateLabel}>From:</span>
            <input
              type="date" value={startDate}
              max={endDate}
              onChange={e => setStartDate(e.target.value)}
              style={S.dateInput}
            />
            <span style={S.dateLabel}>To:</span>
            <input
              type="date" value={endDate}
              min={startDate}
              max={new Date().toISOString().split('T')[0]}
              onChange={e => setEndDate(e.target.value)}
              style={S.dateInput}
            />
          </div>

          <p style={S.hint}>Tick sensors to compare, then click Load Data.</p>

          {/* Sensor selector */}
          <div style={S.sensorRow}>
            {sensors.map((s, i) => (
              <label key={s.id} style={S.checkLabel}>
                <input
                  type="checkbox"
                  checked={histSelected.includes(s.id)}
                  onChange={() => toggleHist(s.id)}
                />
                <span style={S.dot(COLORS[i % COLORS.length])} />
                {s.name}
              </label>
            ))}
            <button style={S.smallBtn} onClick={() => setHistSelected(sensors.map(s => s.id))}>All</button>
            <button style={S.smallBtn} onClick={() => { setHistSelected([]); setHistSeries([]); }}>None</button>
          </div>

          {/* Chart type + Load */}
          <div style={{ display: 'flex', gap: '20px', alignItems: 'center', flexWrap: 'wrap', marginBottom: '20px' }}>
            <div style={S.chartTypeRow}>
              <span style={{ fontSize: '13px', color: '#374151' }}>Chart type:</span>
              {['line', 'area', 'bar'].map(t => (
                <button key={t} style={S.ctBtn(chartType === t)} onClick={() => setChartType(t)}>
                  {t.charAt(0).toUpperCase() + t.slice(1)}
                </button>
              ))}
            </div>
            <button
              style={S.loadBtn(histLoading)}
              onClick={loadHistoricalData}
              disabled={histLoading}
            >
              {histLoading ? 'Loading…' : 'Load Data'}
            </button>
          </div>

          {histError && <div style={S.errorMsg}>⚠ {histError}</div>}

          {/* Results */}
          {histSeries.length > 0 && !histLoading && (
            <>
              {/* Record counts */}
              <div style={S.recordCount}>
                {histSeries.map(s => (
                  <span key={s.id} style={{ marginRight: '18px' }}>
                    <span style={{ color: s.color, fontWeight: '700' }}>●</span>{' '}
                    {s.name}: {s.data.length} records
                  </span>
                ))}
              </div>

              <div style={S.chartsGrid}>
                <div style={S.chartCard}>
                  <p style={S.chartTitle}>Temperature Comparison (°C)</p>
                  {renderMultiChart(histTempMerged, histSeries, chartType, 240)}
                </div>
                <div style={S.chartCard}>
                  <p style={S.chartTitle}>Humidity Comparison (%)</p>
                  {renderMultiChart(histHumMerged, histSeries, chartType, 240)}
                </div>
              </div>
            </>
          )}

          {!histLoading && histSeries.length === 0 && !histError && (
            <div style={S.emptyState}>
              Select sensors and a date range, then click Load Data.
            </div>
          )}
        </div>
      )}

      <div style={{ height: 30 }} />
    </div>
  );
};

export default SensorCompare;