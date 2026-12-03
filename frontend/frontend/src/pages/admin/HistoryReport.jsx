import API_BASE_URL from '../../config';
import React, { useState, useEffect, useMemo, useRef } from 'react';
import {
  LineChart, Line, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer,
  AreaChart, Area, BarChart, Bar, Legend
} from 'recharts';

const SENSOR_COLORS = ['#3b82f6', '#ef4444', '#f59e0b', '#8b5cf6', '#10b981', '#ec4899', '#14b8a6', '#6366f1'];

// ---------- Statistics helpers (ignore NULL / empty / NaN / invalid) ----------
const cleanNumbers = (arr) =>
  arr
    .map(v => (v === null || v === undefined || v === '' ? NaN : parseFloat(v)))
    .filter(v => !isNaN(v) && isFinite(v));

const mean = (vals) => (vals.length ? vals.reduce((a, b) => a + b, 0) / vals.length : null);

const median = (vals) => {
  if (!vals.length) return null;
  const s = [...vals].sort((a, b) => a - b);
  const mid = Math.floor(s.length / 2);
  return s.length % 2 ? s[mid] : (s[mid - 1] + s[mid]) / 2;
};

const mode = (vals) => {
  if (!vals.length) return 'No Mode';
  const counts = {};
  vals.forEach(v => { const k = Number(v.toFixed(2)); counts[k] = (counts[k] || 0) + 1; });
  const max = Math.max(...Object.values(counts));
  if (max === 1) return 'No Mode';
  const modes = Object.keys(counts).filter(k => counts[k] === max).map(Number);
  return modes.join(', ');
};

const fmt = (v) => (v === null || v === undefined ? '—' : (typeof v === 'number' ? v.toFixed(2) : v));

const HistoryReport = () => {
  const [sensors, setSensors] = useState([]);
  const [selectedSensors, setSelectedSensors] = useState([]);
  const [tempChartType, setTempChartType] = useState('line');
  const [humidityChartType, setHumidityChartType] = useState('area');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [page, setPage] = useState(1);
  const [fadeIn, setFadeIn] = useState(false);
  const [perSensorData, setPerSensorData] = useState({});
  const [tableData, setTableData] = useState({ data: [], page: 1, limit: 100, count: 0 });
  const [loadingProgress, setLoadingProgress] = useState(0);
  const [isLoading, setIsLoading] = useState(false);

  const [dropdownOpen, setDropdownOpen] = useState(false);
  const [sensorSearch, setSensorSearch] = useState('');
  const dropdownRef = useRef(null);

  const itemsPerPage = 100;

  useEffect(() => {
    const today = new Date().toISOString().split('T')[0];
    setStartDate(today);
    setEndDate(today);
  }, []);

  useEffect(() => {
    fetch(`${API_BASE_URL}/beans/getSensors.php`)
      .then(res => res.json())
      .then(data => {
        setSensors(data);
        if (data.length > 0) setSelectedSensors([data[0].id]);
      });
    setTimeout(() => setFadeIn(true), 100);
  }, []);

  useEffect(() => {
    const handler = (e) => {
      if (dropdownRef.current && !dropdownRef.current.contains(e.target)) setDropdownOpen(false);
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, []);

  useEffect(() => {
    if (selectedSensors.length === 0 || !startDate || !endDate) {
      setPerSensorData({});
      return;
    }
    setIsLoading(true);
    setLoadingProgress(0);
    const progressInterval = setInterval(() => {
      setLoadingProgress(prev => (prev + Math.random() * 10 > 90 ? 90 : prev + Math.random() * 10));
    }, 300);

    Promise.all(
      selectedSensors.map(id =>
        fetch(`${API_BASE_URL}/beans/fetch_history_all.php?sensor_id=${id}&start=${startDate}&end=${endDate}`)
          .then(res => res.json())
          .then(fullData => {
            const raw = Array.isArray(fullData.parsed)
              ? fullData.parsed
              : (Array.isArray(fullData) ? fullData : []);
            const cleaned = raw.filter(d => d.time && !isNaN(d.temperature) && !isNaN(d.humidity));
            return { id, cleaned };
          })
          .catch(() => ({ id, cleaned: [] }))
      )
    )
      .then(results => {
        clearInterval(progressInterval);
        setLoadingProgress(100);
        const map = {};
        results.forEach(r => { map[r.id] = r.cleaned; });
        setPerSensorData(map);
        setPage(1);
        setTimeout(() => setIsLoading(false), 500);
      })
      .catch(() => {
        clearInterval(progressInterval);
        setIsLoading(false);
      });
  }, [selectedSensors, startDate, endDate]);

  const sensorName = (id) => {
    const s = sensors.find(x => String(x.id) === String(id));
    return s ? s.name : `Sensor ${id}`;
  };
  const colorFor = (id) => {
    const idx = selectedSensors.indexOf(id);
    return SENSOR_COLORS[(idx < 0 ? 0 : idx) % SENSOR_COLORS.length];
  };

  const allRows = useMemo(() => {
    const rows = [];
    selectedSensors.forEach(id => {
      (perSensorData[id] || []).forEach(d => {
        const [date, time] = d.time.split(' ');
        rows.push({
          sensorId: id,
          sensor: sensorName(id),
          date, time,
          temperature: d.temperature,
          humidity: d.humidity,
          status: 'Active'
        });
      });
    });
    rows.sort((a, b) => `${a.date} ${a.time}`.localeCompare(`${b.date} ${b.time}`));
    return rows;
  }, [perSensorData, selectedSensors, sensors]);

  useEffect(() => {
    const start = (page - 1) * itemsPerPage;
    const paginated = allRows.slice(start, start + itemsPerPage);
    setTableData({ data: paginated, page, limit: itemsPerPage, count: allRows.length });
  }, [allRows, page]);

  const tempChartData = useMemo(() => buildMerged('temperature'), [perSensorData, selectedSensors]);
  const humidityChartData = useMemo(() => buildMerged('humidity'), [perSensorData, selectedSensors]);

  function buildMerged(field) {
    const byTime = {};
    selectedSensors.forEach(id => {
      (perSensorData[id] || []).forEach(d => {
        if (!byTime[d.time]) byTime[d.time] = { time: d.time };
        const val = parseFloat(d[field]);
        byTime[d.time][`s_${id}`] = isNaN(val) ? null : val;
      });
    });
    return Object.values(byTime).sort((a, b) => a.time.localeCompare(b.time));
  }

  const stats = useMemo(() => {
    return selectedSensors.map(id => {
      const rows = perSensorData[id] || [];
      const temps = cleanNumbers(rows.map(r => r.temperature));
      const hums = cleanNumbers(rows.map(r => r.humidity));
      return {
        id,
        name: sensorName(id),
        records: rows.length,
        tMean: mean(temps), tMedian: median(temps), tMode: mode(temps),
        tMin: temps.length ? Math.min(...temps) : null, tMax: temps.length ? Math.max(...temps) : null,
        hMean: mean(hums), hMedian: median(hums), hMode: mode(hums),
        hMin: hums.length ? Math.min(...hums) : null, hMax: hums.length ? Math.max(...hums) : null,
      };
    });
  }, [perSensorData, selectedSensors, sensors]);

  const summary = useMemo(() => {
    const allT = [], allH = [];
    selectedSensors.forEach(id => {
      (perSensorData[id] || []).forEach(r => {
        const t = parseFloat(r.temperature), h = parseFloat(r.humidity);
        if (!isNaN(t) && isFinite(t)) allT.push(t);
        if (!isNaN(h) && isFinite(h)) allH.push(h);
      });
    });
    return {
      sensorsSelected: selectedSensors.length,
      totalRecords: allT.length || allRows.length,
      tempMean: mean(allT), tempMedian: median(allT), tempMode: mode(allT),
      humMean: mean(allH), humMedian: median(allH), humMode: mode(allH),
    };
  }, [perSensorData, selectedSensors, allRows]);

  const toggleSensor = (id) => {
    setSelectedSensors(prev =>
      prev.includes(id) ? prev.filter(x => x !== id) : [...prev, id]
    );
  };
  const selectAll = () => setSelectedSensors(sensors.map(s => s.id));
  const unselectAll = () => setSelectedSensors([]);

  const filteredSensorList = sensors.filter(s =>
    s.name.toLowerCase().includes(sensorSearch.toLowerCase())
  );

  const selectedLabel = selectedSensors.length === 0
    ? 'Select Sensors'
    : selectedSensors.map(id => sensorName(id)).join(', ');

  const downloadReport = async () => {
    const downloadSensor = selectedSensors[0];
    if (!downloadSensor) { alert('Select at least one sensor.'); return; }
    const diffDays = (new Date(endDate) - new Date(startDate)) / (1000 * 60 * 60 * 24);
    if (diffDays > 60) { alert('Only up to 60 days of data can be downloaded.'); return; }

    const formattedData = (perSensorData[downloadSensor] || []).map(row => {
      const [date, time] = row.time.split(' ');
      return { date, time, temperature: row.temperature, humidity: row.humidity, status: 'Active' };
    });

    try {
      setIsLoading(true);
      setLoadingProgress(0);
      const progressInterval = setInterval(() => {
        setLoadingProgress(prev => (prev + Math.random() * 20 > 90 ? 90 : prev + Math.random() * 20));
      }, 200);

      const res = await fetch(`${API_BASE_URL}/hashing/generate_secure_download.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ sensor_id: downloadSensor, start: startDate, end: endDate, data: formattedData })
      });
      clearInterval(progressInterval);
      setLoadingProgress(100);
      if (!res.ok) throw new Error('Server error');

      const blob = await res.blob();
      const link = document.createElement('a');
      link.href = URL.createObjectURL(blob);
      link.download = `sensor_${downloadSensor}_report.xlsx`;
      document.body.appendChild(link);
      link.click();
      link.remove();
    } catch (err) {
      alert('Download failed: ' + err.message);
    } finally {
      setTimeout(() => setIsLoading(false), 500);
    }
  };

  const renderMultiChart = (type, data, yLabel) => {
    const margin = { top: 10, right: 20, left: 10, bottom: 40 };
    const xAxis = (
      <XAxis
        dataKey="time"
        tick={{ fontSize: 10, fill: '#666' }}
        minTickGap={20}
        angle={-35}
        textAnchor="end"
        height={50}
        interval="preserveStartEnd"
        tickFormatter={(t) => (t && t.length >= 16 ? t.slice(5, 16) : t)}
      />
    );
    const yAxis = (
      <YAxis
        tick={{ fontSize: 12, fill: '#666' }}
        domain={['auto', 'auto']}
        width={55}
        label={{ value: yLabel, angle: -90, position: 'insideLeft', style: { fill: '#666', fontSize: 12 } }}
      />
    );
    const grid = <CartesianGrid strokeDasharray="3 3" stroke="#e0e0e0" />;
    const tip = <Tooltip contentStyle={{ backgroundColor: '#fff', border: '1px solid #ccc' }} />;
    const legend = <Legend />;

    if (type === 'bar') {
      return (
        <BarChart data={data} margin={margin}>
          {grid}{xAxis}{yAxis}{tip}{legend}
          {selectedSensors.map(id => (
            <Bar key={id} dataKey={`s_${id}`} name={sensorName(id)} fill={colorFor(id)} />
          ))}
        </BarChart>
      );
    }
    if (type === 'area') {
      return (
        <AreaChart data={data} margin={margin}>
          {grid}{xAxis}{yAxis}{tip}{legend}
          {selectedSensors.map(id => (
            <Area key={id} type="monotone" dataKey={`s_${id}`} name={sensorName(id)}
              stroke={colorFor(id)} fill={colorFor(id)} fillOpacity={0.25} connectNulls dot={false} />
          ))}
        </AreaChart>
      );
    }
    return (
      <LineChart data={data} margin={margin}>
        {grid}{xAxis}{yAxis}{tip}{legend}
        {selectedSensors.map(id => (
          <Line key={id} type="monotone" dataKey={`s_${id}`} name={sensorName(id)}
            stroke={colorFor(id)} strokeWidth={2} dot={false} connectNulls />
        ))}
      </LineChart>
    );
  };

  const styles = {
    container: { width: '100%', maxWidth: '1200px', margin: '0 auto', backgroundColor: '#dae2f7', minHeight: '100vh', opacity: fadeIn ? 1 : 0, transform: fadeIn ? 'translateY(0)' : 'translateY(20px)', transition: 'opacity 0.8s ease, transform 0.8s ease', position: 'relative' },
    header: { backgroundColor: '#1e3a8a', padding: '20px', textAlign: 'center' },
    headerTitle: { color: 'white', margin: '0', fontSize: '24px', fontWeight: 'bold' },
    sensorNavigation: { display: 'flex', justifyContent: 'flex-end', alignItems: 'center', gap: '10px', margin: '20px' },
    sensorLabel: { fontWeight: 'normal', fontSize: '14px', color: '#374151', marginRight: '4px', whiteSpace: 'nowrap' },
    msWrapper: { position: 'relative', width: '320px' },
    msControl: { width: '100%', padding: '10px', fontSize: '14px', borderRadius: '6px', border: '1px solid #ccc', backgroundColor: '#fff', color: '#1f2937', cursor: 'pointer', textAlign: 'left', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
    msPanel: { position: 'absolute', top: '110%', left: 0, right: 0, backgroundColor: '#fff', border: '1px solid #ccc', borderRadius: '6px', boxShadow: '0 4px 12px rgba(0,0,0,0.15)', zIndex: 50, padding: '8px' },
    msSearch: { width: '100%', padding: '8px', marginBottom: '8px', border: '1px solid #d1d5db', borderRadius: '4px', fontSize: '13px', boxSizing: 'border-box' },
    msActions: { display: 'flex', gap: '8px', marginBottom: '8px' },
    msActionBtn: { flex: 1, padding: '6px', fontSize: '12px', border: '1px solid #d1d5db', borderRadius: '4px', backgroundColor: '#f9fafb', cursor: 'pointer' },
    msOption: { display: 'flex', alignItems: 'center', gap: '8px', padding: '6px 4px', fontSize: '14px', cursor: 'pointer' },
    dateRangeContainer: { display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '20px', margin: '20px', flexWrap: 'wrap' },
    dateInputGroup: { display: 'flex', alignItems: 'center', gap: '10px', backgroundColor: 'white', padding: '10px', borderRadius: '8px', boxShadow: '0 2px 4px rgba(0,0,0,0.1)' },
    dateInput: { padding: '10px 12px', border: '1px solid #d1d5db', borderRadius: '6px', fontSize: '14px', backgroundColor: 'white', outline: 'none', minWidth: '160px', boxShadow: 'inset 0 1px 2px rgba(0,0,0,0.05)' },
    dateRangeTo: { color: '#6b7280', fontSize: '14px', fontWeight: '500', padding: '0 5px' },
    downloadButton: { backgroundColor: '#3b82f6', color: 'white', border: 'none', padding: '10px 20px', borderRadius: '6px', fontSize: '14px', fontWeight: '500', cursor: 'pointer', boxShadow: '0 2px 4px rgba(0,0,0,0.1)' },
    card: { margin: '20px', backgroundColor: 'white', borderRadius: '8px', padding: '20px', boxShadow: '0 2px 4px rgba(0,0,0,0.1)' },
    cardTitle: { margin: '0 0 16px 0', fontSize: '18px', color: '#1f2937', fontWeight: '600' },
    tableScrollContainer: { overflowX: 'auto', maxHeight: '300px', overflowY: 'auto', border: '1px solid #e5e7eb', borderRadius: '6px' },
    table: { width: '100%', borderCollapse: 'collapse', fontSize: '14px' },
    tableHeaderRow: { backgroundColor: '#f9fafb' },
    tableHeader: { padding: '12px 16px', textAlign: 'left', fontWeight: '600', color: '#374151', borderBottom: '2px solid #e5e7eb', position: 'sticky', top: 0, backgroundColor: '#f9fafb' },
    tableRowEven: { backgroundColor: '#ffffff' },
    tableRowOdd: { backgroundColor: '#f9fafb' },
    tableCell: { padding: '12px 16px', borderBottom: '1px solid #e5e7eb', color: '#374151' },
    statusBadge: { padding: '4px 8px', borderRadius: '12px', fontSize: '12px', fontWeight: '500' },
    statusActive: { backgroundColor: '#d1fae5', color: '#065f46' },
    sensorChip: { display: 'inline-block', padding: '2px 8px', borderRadius: '10px', fontSize: '12px', fontWeight: 600, color: '#fff' },
    summaryGrid: { display: 'flex', flexWrap: 'wrap', gap: '16px' },
    summaryBox: { flex: '1', minWidth: '140px', backgroundColor: '#f3f6fd', borderRadius: '8px', padding: '14px', textAlign: 'center' },
    summaryLabel: { fontSize: '12px', color: '#6b7280', marginBottom: '6px' },
    summaryValue: { fontSize: '18px', fontWeight: 700, color: '#1e3a8a' },
    chartsContainer: { display: 'flex', gap: '20px', margin: '20px', flexWrap: 'wrap' },
    chartCard: { flex: '1', backgroundColor: 'white', borderRadius: '8px', padding: '20px', boxShadow: '0 2px 4px rgba(0,0,0,0.1)', minWidth: '400px' },
    chartHeader: { display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '20px' },
    chartTitle: { margin: '0', fontSize: '18px', color: '#1f2937', fontWeight: '600' },
    chartControls: { display: 'flex', gap: '8px' },
    controlButton: { backgroundColor: 'transparent', border: '1px solid #d1d5db', color: '#6b7280', padding: '6px 12px', borderRadius: '4px', fontSize: '12px', cursor: 'pointer' },
    controlButtonActive: { backgroundColor: '#3b82f6', border: '1px solid #3b82f6', color: 'white', padding: '6px 12px', borderRadius: '4px', fontSize: '12px', cursor: 'pointer' },
    chartWrapper: { width: '100%', height: '300px' },
    loadingOverlay: { position: 'fixed', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: 'rgba(0,0,0,0.7)', display: 'flex', justifyContent: 'center', alignItems: 'center', zIndex: 1000, flexDirection: 'column', color: 'white' },
    loadingContainer: { width: '300px', backgroundColor: '#2d3748', borderRadius: '8px', padding: '20px', boxShadow: '0 4px 12px rgba(0,0,0,0.3)', textAlign: 'center' },
    progressBarContainer: { width: '100%', height: '20px', backgroundColor: '#4a5568', borderRadius: '10px', margin: '15px 0', overflow: 'hidden' },
    progressBar: { height: '100%', backgroundColor: '#4299e1', borderRadius: '10px', transition: 'width 0.3s ease', width: `${loadingProgress}%` },
    loadingText: { marginBottom: '10px', fontSize: '16px', fontWeight: '500' },
    loadingPercentage: { fontSize: '14px', color: '#cbd5e0' },
    paginationButton: { padding: '8px 16px', margin: '0 5px', backgroundColor: '#e2e8f0', border: 'none', borderRadius: '4px', cursor: 'pointer' },
  };

  return (
    <div style={styles.container}>
      {isLoading && (
        <div style={styles.loadingOverlay}>
          <div style={styles.loadingContainer}>
            <div style={styles.loadingText}>Loading Sensor Data...</div>
            <div style={styles.progressBarContainer}><div style={styles.progressBar}></div></div>
            <div style={styles.loadingPercentage}>{Math.round(loadingProgress)}%</div>
          </div>
        </div>
      )}

      <div style={styles.header}>
        <h1 style={styles.headerTitle}>History and Report</h1>
      </div>

      <div style={styles.sensorNavigation}>
        <label style={styles.sensorLabel}>Select Sensors:</label>
        <div style={styles.msWrapper} ref={dropdownRef}>
          <button style={styles.msControl} onClick={() => setDropdownOpen(o => !o)} disabled={isLoading} title={selectedLabel}>
            {selectedLabel} ▾
          </button>
          {dropdownOpen && (
            <div style={styles.msPanel}>
              <input
                style={styles.msSearch}
                placeholder="Search sensors..."
                value={sensorSearch}
                onChange={(e) => setSensorSearch(e.target.value)}
              />
              <div style={styles.msActions}>
                <button style={styles.msActionBtn} onClick={selectAll}>Select All</button>
                <button style={styles.msActionBtn} onClick={unselectAll}>Unselect All</button>
              </div>
              {filteredSensorList.map(s => (
                <label key={s.id} style={styles.msOption}>
                  <input
                    type="checkbox"
                    checked={selectedSensors.includes(s.id)}
                    onChange={() => toggleSensor(s.id)}
                  />
                  {s.name}
                </label>
              ))}
              {filteredSensorList.length === 0 && (
                <div style={{ fontSize: '13px', color: '#9ca3af', padding: '6px' }}>No sensors found</div>
              )}
            </div>
          )}
        </div>
      </div>

      <div style={styles.dateRangeContainer}>
        <div style={styles.dateInputGroup}>
          <input type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)} style={styles.dateInput} max={endDate} disabled={isLoading} />
          <span style={styles.dateRangeTo}>to</span>
          <input type="date" value={endDate} onChange={(e) => setEndDate(e.target.value)} style={styles.dateInput} min={startDate} max={new Date().toISOString().split('T')[0]} disabled={isLoading} />
        </div>
        <button onClick={downloadReport} style={styles.downloadButton} disabled={isLoading}>Download Report</button>
      </div>

      {selectedSensors.length > 0 && (
        <div style={styles.card}>
          <h3 style={styles.cardTitle}>Sensor Statistics</h3>
          <div style={styles.tableScrollContainer}>
            <table style={styles.table}>
              <thead>
                <tr style={styles.tableHeaderRow}>
                  <th style={styles.tableHeader}>Sensor</th>
                  <th style={styles.tableHeader}>Temp Mean</th>
                  <th style={styles.tableHeader}>Temp Median</th>
                  <th style={styles.tableHeader}>Temp Mode</th>
                  <th style={styles.tableHeader}>Temp Min</th>
                  <th style={styles.tableHeader}>Temp Max</th>
                  <th style={styles.tableHeader}>Hum Mean</th>
                  <th style={styles.tableHeader}>Hum Median</th>
                  <th style={styles.tableHeader}>Hum Mode</th>
                  <th style={styles.tableHeader}>Hum Min</th>
                  <th style={styles.tableHeader}>Hum Max</th>
                </tr>
              </thead>
              <tbody>
                {stats.map((s, i) => (
                  <tr key={s.id} style={i % 2 === 0 ? styles.tableRowEven : styles.tableRowOdd}>
                    <td style={styles.tableCell}>
                      <span style={{ ...styles.sensorChip, backgroundColor: colorFor(s.id) }}>{s.name}</span>
                    </td>
                    <td style={styles.tableCell}>{fmt(s.tMean)}</td>
                    <td style={styles.tableCell}>{fmt(s.tMedian)}</td>
                    <td style={styles.tableCell}>{s.tMode}</td>
                    <td style={styles.tableCell}>{fmt(s.tMin)}</td>
                    <td style={styles.tableCell}>{fmt(s.tMax)}</td>
                    <td style={styles.tableCell}>{fmt(s.hMean)}</td>
                    <td style={styles.tableCell}>{fmt(s.hMedian)}</td>
                    <td style={styles.tableCell}>{s.hMode}</td>
                    <td style={styles.tableCell}>{fmt(s.hMin)}</td>
                    <td style={styles.tableCell}>{fmt(s.hMax)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <div style={{ ...styles.summaryGrid, marginTop: '16px' }}>
            <div style={styles.summaryBox}>
              <div style={styles.summaryLabel}>Overall Temp Mean</div>
              <div style={styles.summaryValue}>{summary.tempMean === null ? '—' : `${summary.tempMean.toFixed(2)}°C`}</div>
            </div>
            <div style={styles.summaryBox}>
              <div style={styles.summaryLabel}>Overall Temp Median</div>
              <div style={styles.summaryValue}>{summary.tempMedian === null ? '—' : `${summary.tempMedian.toFixed(2)}°C`}</div>
            </div>
            <div style={styles.summaryBox}>
              <div style={styles.summaryLabel}>Overall Temp Mode</div>
              <div style={{ ...styles.summaryValue, fontSize: '15px' }}>{summary.tempMode}</div>
            </div>
            <div style={styles.summaryBox}>
              <div style={styles.summaryLabel}>Overall Humidity Mean</div>
              <div style={styles.summaryValue}>{summary.humMean === null ? '—' : `${summary.humMean.toFixed(2)}%`}</div>
            </div>
            <div style={styles.summaryBox}>
              <div style={styles.summaryLabel}>Overall Humidity Median</div>
              <div style={styles.summaryValue}>{summary.humMedian === null ? '—' : `${summary.humMedian.toFixed(2)}%`}</div>
            </div>
            <div style={styles.summaryBox}>
              <div style={styles.summaryLabel}>Overall Humidity Mode</div>
              <div style={{ ...styles.summaryValue, fontSize: '15px' }}>{summary.humMode}</div>
            </div>
          </div>
        </div>
      )}

      <div style={styles.card}>
        <div style={styles.tableScrollContainer}>
          <table style={styles.table}>
            <thead>
              <tr style={styles.tableHeaderRow}>
                <th style={styles.tableHeader}>Sensor</th>
                <th style={styles.tableHeader}>Date</th>
                <th style={styles.tableHeader}>Time</th>
                <th style={styles.tableHeader}>Temperature (°C)</th>
                <th style={styles.tableHeader}>Humidity (%)</th>
                <th style={styles.tableHeader}>Status</th>
              </tr>
            </thead>
            <tbody>
              {tableData.data.map((row, index) => (
                <tr key={index} style={index % 2 === 0 ? styles.tableRowEven : styles.tableRowOdd}>
                  <td style={styles.tableCell}>
                    <span style={{ ...styles.sensorChip, backgroundColor: colorFor(row.sensorId) }}>{row.sensor}</span>
                  </td>
                  <td style={styles.tableCell}>{row.date}</td>
                  <td style={styles.tableCell}>{row.time}</td>
                  <td style={styles.tableCell}>{row.temperature}</td>
                  <td style={styles.tableCell}>{row.humidity}</td>
                  <td style={styles.tableCell}>
                    <span style={{ ...styles.statusBadge, ...styles.statusActive }}>{row.status}</span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <div style={{ textAlign: 'center', marginTop: '10px' }}>
          <button onClick={() => setPage(p => Math.max(1, p - 1))} style={styles.paginationButton} disabled={page === 1 || isLoading}>Previous</button>
          <span style={{ margin: '0 10px' }}>Page {page}</span>
          <button onClick={() => setPage(p => p + 1)} style={styles.paginationButton} disabled={(page * tableData.limit) >= tableData.count || isLoading}>Next</button>
        </div>
      </div>

      <div style={styles.chartsContainer}>
        <div style={styles.chartCard}>
          <div style={styles.chartHeader}>
            <h3 style={styles.chartTitle}>Temperature Graph (°C)</h3>
            <div style={styles.chartControls}>
              {['line', 'bar', 'area'].map(type => (
                <button key={type} style={tempChartType === type ? styles.controlButtonActive : styles.controlButton} onClick={() => setTempChartType(type)} disabled={isLoading}>
                  {type.charAt(0).toUpperCase() + type.slice(1)}
                </button>
              ))}
            </div>
          </div>
          <div style={styles.chartWrapper}>
            <ResponsiveContainer width="100%" height={300}>
              {renderMultiChart(tempChartType, tempChartData, "Temperature (°C)")}
            </ResponsiveContainer>
          </div>
        </div>

        <div style={styles.chartCard}>
          <div style={styles.chartHeader}>
            <h3 style={styles.chartTitle}>Humidity Graph (%)</h3>
            <div style={styles.chartControls}>
              {['line', 'bar', 'area'].map(type => (
                <button key={type} style={humidityChartType === type ? styles.controlButtonActive : styles.controlButton} onClick={() => setHumidityChartType(type)} disabled={isLoading}>
                  {type.charAt(0).toUpperCase() + type.slice(1)}
                </button>
              ))}
            </div>
          </div>
          <div style={styles.chartWrapper}>
            <ResponsiveContainer width="100%" height={300}>
              {renderMultiChart(humidityChartType, humidityChartData, "Humidity (%)")}
            </ResponsiveContainer>
          </div>
        </div>
      </div>
    </div>
  );
};

export default HistoryReport;