import React, { useState, useEffect, useMemo, useCallback } from 'react';
import {
  Box, TextField, Button, Typography, Table, TableHead,
  TableRow, TableCell, TableBody, Paper, CircularProgress,
  Dialog, DialogTitle, DialogContent, DialogActions, MenuItem, Grid
} from '@mui/material';
import API_BASE_URL from '../../config';

const API = `${API_BASE_URL}/beans/Calibration.php`;

const DISTRIBUTION_OPTIONS = [
  'Normal (Gaussian)',
  'Rectangular (Uniform)',
  'Triangular',
  'U-shaped',
];

const CALIBRATION_STATUS_OPTIONS = ['Pending', 'Calibrated', 'Failed', 'Expired'];

const CALIBRATION_STATUS_COLORS = {
  Pending: { backgroundColor: '#fef3c7', color: '#92400e' },
  Calibrated: { backgroundColor: '#d1fae5', color: '#065f46' },
  Failed: { backgroundColor: '#fee2e2', color: '#991b1b' },
  Expired: { backgroundColor: '#e5e7eb', color: '#374151' },
};

const EMPTY_FORM = {
  sensor_id: '',
  sensor_type: '',
  performance_date: '',
  performance_location: '',
  latitude: '',
  longitude: '',
  reference_standard: '',
  calibration_method: '',
  standard_measurement_uncertainty: '',
  coverage_factor: '2',
  expanded_measurement_uncertainty: '',
  distribution: 'Normal (Gaussian)',
  calibration_status: 'Pending',
};

const NUMERIC_KEYS = [
  'latitude',
  'longitude',
  'standard_measurement_uncertainty',
  'coverage_factor',
  'expanded_measurement_uncertainty',
];

const styles = {
  container: {
    width: '100%',
    maxWidth: '1200px',
    margin: '0 auto',
    fontFamily: 'Arial, sans-serif',
    backgroundColor: '#dae2f7',
    minHeight: '100vh',
    opacity: 0,
    transform: 'translateY(10px)',
    animation: 'fadeInUp 0.5s ease-out forwards',
  },
  header: { backgroundColor: '#1e3a8a', padding: '20px', textAlign: 'center' },
  headerTitle: { color: 'white', margin: '0', fontSize: '24px', fontWeight: 'bold' },
  sectionContainer: { backgroundColor: '#ffffff', margin: '20px', padding: '24px 20px', borderRadius: '8px' },
  sectionTitle: { color: '#374151', margin: '0 0 16px 0', fontSize: '18px', fontWeight: 'bold' },
  groupTitle: {
    color: '#1e3a8a',
    margin: '18px 0 12px 0',
    fontSize: '13px',
    fontWeight: 'bold',
    textTransform: 'uppercase',
    letterSpacing: '0.5px',
  },
  description: { color: '#4b5563', fontSize: '14px', lineHeight: 1.6, margin: 0 },
  tableHeader: {
    backgroundColor: '#e0e7ff',
    '& .MuiTableCell-head': { fontWeight: 'bold', color: '#1e3a8a', fontSize: '13px', whiteSpace: 'nowrap' },
  },
  tableRow: {
    '&:nth-of-type(odd)': { backgroundColor: '#f9fafb' },
    '& .MuiTableCell-body': { fontSize: '13px', padding: '10px 12px' },
  },
  actionButton: { minWidth: '58px', marginRight: '6px', marginBottom: '4px', fontSize: '11px', padding: '4px 8px' },
  buttonPrimary: { backgroundColor: '#1e3a8a', color: '#fff' },
  buttonSecondary: { backgroundColor: '#6b7280', color: '#fff' },
  buttonDccs: { backgroundColor: '#0f766e', color: '#fff' },
  badge: { padding: '4px 10px', borderRadius: '12px', fontSize: '12px', fontWeight: '500', display: 'inline-block' },
  loadingContainer: { display: 'flex', justifyContent: 'center', alignItems: 'center', height: '160px', width: '100%' },
  banner: { margin: '0 0 16px 0', padding: '12px 16px', borderRadius: '6px', fontSize: '13px' },
  bannerSuccess: { backgroundColor: '#d1fae5', color: '#065f46', border: '1px solid #a7f3d0' },
  bannerError: { backgroundColor: '#fee2e2', color: '#991b1b', border: '1px solid #fca5a5' },
  searchRow: {
    display: 'flex',
    justifyContent: 'space-between',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: '12px',
    marginBottom: '16px',
  },
};

const StatusBadge = ({ value, colorMap }) => {
  if (!value) return <span style={{ color: '#9ca3af' }}>—</span>;
  const colors = colorMap[value] || { backgroundColor: '#f3f4f6', color: '#374151' };
  return <span style={{ ...styles.badge, ...colors }}>{value}</span>;
};

const Calibration = () => {
  const [sensors, setSensors] = useState([]);
  const [records, setRecords] = useState([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');

  const [showForm, setShowForm] = useState(false);
  const [form, setForm] = useState(EMPTY_FORM);
  const [fieldErrors, setFieldErrors] = useState({});
  const [editId, setEditId] = useState(null);
  const [saving, setSaving] = useState(false);
  const [banner, setBanner] = useState(null);

  const [filterSensorId, setFilterSensorId] = useState('');
  const [search, setSearch] = useState('');
  const [viewRecord, setViewRecord] = useState(null);

  const [dccsDialog, setDccsDialog] = useState(null);
  const [dccsLoading, setDccsLoading] = useState(false);

  const fetchSensors = async () => {
    try {
      const res = await fetch(`${API}?list_sensors=1`);
      if (!res.ok) return;
      const data = await res.json();
      setSensors(Array.isArray(data) ? data : []);
    } catch {
      setSensors([]);
    }
  };

  const fetchRecords = useCallback(async (sensorFilter = '') => {
    setLoading(true);
    setLoadError('');
    try {
      const url = sensorFilter ? `${API}?sensor_id=${encodeURIComponent(sensorFilter)}` : API;
      const res = await fetch(url);
      if (!res.ok) throw new Error(`Server returned ${res.status}`);
      const data = await res.json();
      setRecords(Array.isArray(data) ? data : []);
    } catch {
      setLoadError('Unable to load calibration records. Please check the backend connection and try again.');
      setRecords([]);
    }
    setLoading(false);
  }, []);

  useEffect(() => {
    fetchSensors();
    fetchRecords('');
  }, [fetchRecords]);

  const sensorById = useMemo(() => {
    const map = {};
    sensors.forEach((s) => {
      map[s.sensor_id] = s;
    });
    return map;
  }, [sensors]);

  const resetForm = () => {
    setForm({
      ...EMPTY_FORM,
      performance_date: new Date().toISOString().slice(0, 10),
    });
    setFieldErrors({});
    setEditId(null);
  };

  const handleSensorSelect = (e) => {
    const sid = e.target.value;
    const s = sensorById[sid];
    setForm((prev) => ({
      ...prev,
      sensor_id: sid,
      sensor_type: s ? (s.sensor_type || s.sensor_model || '') : prev.sensor_type,
    }));
    if (fieldErrors.sensor_id) {
      setFieldErrors((prev) => ({ ...prev, sensor_id: null }));
    }
  };

  const handleChange = (key) => (e) => {
    const val = e.target.value;
    setForm((prev) => {
      const next = { ...prev, [key]: val };
      if (key === 'standard_measurement_uncertainty' || key === 'coverage_factor') {
        const u = parseFloat(key === 'standard_measurement_uncertainty' ? val : next.standard_measurement_uncertainty);
        const k = parseFloat(key === 'coverage_factor' ? val : next.coverage_factor);
        if (!isNaN(u) && !isNaN(k)) {
          next.expanded_measurement_uncertainty = String(Number((u * k).toFixed(4)));
        }
      }
      return next;
    });
    if (fieldErrors[key]) {
      setFieldErrors((prev) => ({ ...prev, [key]: null }));
    }
  };

  const validate = () => {
    const errors = {};
    if (!String(form.sensor_id || '').trim()) {
      errors.sensor_id = 'Please select a sensor.';
    }
    if (!String(form.performance_date || '').trim()) {
      errors.performance_date = 'Performance date is required.';
    } else if (isNaN(new Date(form.performance_date).getTime())) {
      errors.performance_date = 'Enter a valid date.';
    }
    NUMERIC_KEYS.forEach((k) => {
      const val = String(form[k] ?? '').trim();
      if (val !== '' && isNaN(Number(val))) {
        errors[k] = 'Must be a valid number.';
      }
    });
    setFieldErrors(errors);
    return Object.keys(errors).length === 0;
  };

  const handleSubmit = async () => {
    setBanner(null);
    if (!validate()) {
      setBanner({ type: 'error', message: 'Please fix the highlighted fields before saving.' });
      return;
    }

    const type = editId ? 'edit' : 'add';
    const payload = {
      type,
      ...form,
      ...(editId ? { calibration_id: editId } : {}),
    };

    setSaving(true);
    try {
      const res = await fetch(API, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const result = await res.json();
      if (result.success) {
        setBanner({ type: 'success', message: result.message || 'Calibration record saved successfully.' });
        resetForm();
        setShowForm(false);
        fetchRecords(filterSensorId);
      } else {
        setBanner({ type: 'error', message: result.message || 'Save failed. Please try again.' });
      }
    } catch {
      setBanner({ type: 'error', message: 'Network error — could not reach the server.' });
    }
    setSaving(false);
  };

  const handleEdit = (record) => {
    setForm({
      sensor_id: record.sensor_id ?? '',
      sensor_type: record.sensor_type ?? '',
      performance_date: record.performance_date ? String(record.performance_date).slice(0, 10) : '',
      performance_location: record.performance_location ?? '',
      latitude: record.latitude ?? '',
      longitude: record.longitude ?? '',
      reference_standard: record.reference_standard ?? '',
      calibration_method: record.calibration_method ?? '',
      standard_measurement_uncertainty: record.standard_measurement_uncertainty ?? '',
      coverage_factor: record.coverage_factor ?? '2',
      expanded_measurement_uncertainty: record.expanded_measurement_uncertainty ?? '',
      distribution: record.distribution ?? 'Normal (Gaussian)',
      calibration_status: record.calibration_status ?? 'Pending',
    });
    setEditId(record.calibration_id);
    setFieldErrors({});
    setBanner(null);
    setShowForm(true);
  };

  const handleDelete = async (calibrationId) => {
    if (!window.confirm('Delete this calibration record? This cannot be undone.')) return;
    try {
      const res = await fetch(API, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ type: 'delete', calibration_id: calibrationId }),
      });
      const result = await res.json();
      setBanner({ type: result.success ? 'success' : 'error', message: result.message || 'Deleted.' });
      fetchRecords(filterSensorId);
    } catch {
      setBanner({ type: 'error', message: 'Network error — could not delete the record.' });
    }
  };

  const handleViewDccs = async (calibrationId) => {
    setDccsLoading(true);
    setDccsDialog({ calibrationId, data: null, error: null });
    try {
      const res = await fetch(`${API}?format=dccs&calibration_id=${encodeURIComponent(calibrationId)}`);
      const data = await res.json();
      if (!res.ok || data.success === false) {
        setDccsDialog({ calibrationId, data: null, error: data.message || 'Failed to generate DCCS JSON-LD.' });
      } else {
        setDccsDialog({ calibrationId, data, error: null });
      }
    } catch {
      setDccsDialog({ calibrationId, data: null, error: 'Network error while generating DCCS export.' });
    }
    setDccsLoading(false);
  };

  const handleDownloadDccs = () => {
    if (!dccsDialog?.data) return;
    const blob = new Blob([JSON.stringify(dccsDialog.data, null, 2)], { type: 'application/ld+json' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `dccs_${dccsDialog.calibrationId}.jsonld`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
  };

  const filteredRecords = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return records;
    return records.filter((r) =>
      [
        r.sensor_id,
        r.sensor_label,
        r.sensor_model,
        r.system_label,
        r.sensor_type,
        r.performance_location,
        r.reference_standard,
        r.calibration_method,
        r.distribution,
        r.calibration_status,
      ]
        .filter(Boolean)
        .some((v) => String(v).toLowerCase().includes(q))
    );
  }, [records, search]);

  const formatSensorDisplay = (row) => {
    if (row.sensor_label) return row.sensor_label;
    const s = sensorById[row.sensor_id];
    if (s) return s.label || s.sensor_model || row.sensor_id;
    return row.sensor_model || row.sensor_id;
  };

  return (
    <Box sx={styles.container}>
      <style>
        {`
          @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
          }
        `}
      </style>

      <Box sx={styles.header}>
        <Typography sx={styles.headerTitle}>Calibration</Typography>
      </Box>

      <Paper sx={styles.sectionContainer}>
        <p style={styles.description}>
          Manage metrology-grade sensor calibration records aligned with the Digital Calibration Certificate Schema (DCCS)
          and SSN/SOSA RDF exports — track reference standards, measurement uncertainties, coverage factors, and calibration status.
        </p>
      </Paper>

      {banner && (
        <Box sx={{ mx: '20px' }}>
          <div style={{ ...styles.banner, ...(banner.type === 'success' ? styles.bannerSuccess : styles.bannerError) }}>
            {banner.message}
          </div>
        </Box>
      )}

      <Paper sx={styles.sectionContainer}>
        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: showForm ? 2 : 0 }}>
          <Typography sx={styles.sectionTitle} style={{ marginBottom: showForm ? '12px' : 0 }}>
            {showForm ? (editId ? 'Edit Calibration Record' : 'Add Calibration Record') : 'Calibration Records'}
          </Typography>
          {!showForm && (
            <Button
              variant="contained"
              sx={styles.buttonPrimary}
              onClick={() => { resetForm(); setBanner(null); setShowForm(true); }}
            >
              + Add Calibration
            </Button>
          )}
        </Box>

        {showForm && (
          <>
            <Typography sx={styles.groupTitle}>Sensor Identification</Typography>
            <Grid container spacing={2}>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  select
                  label="Sensor *"
                  value={form.sensor_id}
                  onChange={handleSensorSelect}
                  error={!!fieldErrors.sensor_id}
                  helperText={fieldErrors.sensor_id || 'Select a registered sensor'}
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                >
                  <MenuItem value=""><em>Select a sensor</em></MenuItem>
                  {sensors.map((s) => (
                    <MenuItem key={s.sensor_id} value={s.sensor_id}>
                      {s.label || s.sensor_model} {s.system_label ? `(${s.system_label})` : ''}
                    </MenuItem>
                  ))}
                </TextField>
              </Grid>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  label="Sensor Type"
                  value={form.sensor_type}
                  onChange={handleChange('sensor_type')}
                  placeholder="e.g., BME280"
                  helperText="Auto-filled from sensor metadata"
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
            </Grid>

            <Typography sx={styles.groupTitle}>Performance & Location</Typography>
            <Grid container spacing={2}>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  type="date"
                  label="Performance Date *"
                  value={form.performance_date}
                  onChange={handleChange('performance_date')}
                  error={!!fieldErrors.performance_date}
                  helperText={fieldErrors.performance_date || ' '}
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  label="Performance Location"
                  value={form.performance_location}
                  onChange={handleChange('performance_location')}
                  placeholder="e.g., CSIR-NPL Environmental Standards Lab"
                  helperText=" "
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  type="number"
                  label="Latitude"
                  value={form.latitude}
                  onChange={handleChange('latitude')}
                  error={!!fieldErrors.latitude}
                  helperText={fieldErrors.latitude || ' '}
                  placeholder="e.g., 28.6372"
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  type="number"
                  label="Longitude"
                  value={form.longitude}
                  onChange={handleChange('longitude')}
                  error={!!fieldErrors.longitude}
                  helperText={fieldErrors.longitude || ' '}
                  placeholder="e.g., 77.1701"
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
            </Grid>

            <Typography sx={styles.groupTitle}>Metrology & Uncertainty</Typography>
            <Grid container spacing={2}>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  label="Reference Standard"
                  value={form.reference_standard}
                  onChange={handleChange('reference_standard')}
                  placeholder="e.g., SPRT-25Ω & Chilled Mirror Hygrometer"
                  helperText=" "
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  label="Calibration Method"
                  value={form.calibration_method}
                  onChange={handleChange('calibration_method')}
                  placeholder="e.g., Comparison in Controlled Climate Chamber"
                  helperText=" "
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 4 }}>
                <TextField
                  type="number"
                  label="Standard Uncertainty (u)"
                  value={form.standard_measurement_uncertainty}
                  onChange={handleChange('standard_measurement_uncertainty')}
                  error={!!fieldErrors.standard_measurement_uncertainty}
                  helperText={fieldErrors.standard_measurement_uncertainty || ' '}
                  placeholder="e.g., 0.08"
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 4 }}>
                <TextField
                  type="number"
                  label="Coverage Factor (k)"
                  value={form.coverage_factor}
                  onChange={handleChange('coverage_factor')}
                  error={!!fieldErrors.coverage_factor}
                  helperText={fieldErrors.coverage_factor || ' '}
                  placeholder="e.g., 2.0"
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 4 }}>
                <TextField
                  type="number"
                  label="Expanded Uncertainty (U)"
                  value={form.expanded_measurement_uncertainty}
                  onChange={handleChange('expanded_measurement_uncertainty')}
                  error={!!fieldErrors.expanded_measurement_uncertainty}
                  helperText={fieldErrors.expanded_measurement_uncertainty || 'Auto-computed as u × k'}
                  placeholder="e.g., 0.16"
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                />
              </Grid>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  select
                  label="Distribution"
                  value={form.distribution}
                  onChange={handleChange('distribution')}
                  helperText=" "
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                >
                  <MenuItem value=""><em>Not set</em></MenuItem>
                  {DISTRIBUTION_OPTIONS.map((opt) => (
                    <MenuItem key={opt} value={opt}>{opt}</MenuItem>
                  ))}
                </TextField>
              </Grid>
              <Grid size={{ xs: 12, sm: 6 }}>
                <TextField
                  select
                  label="Calibration Status"
                  value={form.calibration_status}
                  onChange={handleChange('calibration_status')}
                  helperText=" "
                  fullWidth
                  size="small"
                  InputLabelProps={{ shrink: true }}
                >
                  {CALIBRATION_STATUS_OPTIONS.map((opt) => (
                    <MenuItem key={opt} value={opt}>{opt}</MenuItem>
                  ))}
                </TextField>
              </Grid>
            </Grid>

            <Box sx={{ mt: 2 }}>
              <Button variant="contained" sx={styles.buttonPrimary} onClick={handleSubmit} disabled={saving}>
                {saving ? 'Saving...' : editId ? 'Update Record' : 'Save Record'}
              </Button>
              <Button
                variant="contained"
                sx={{ ...styles.buttonSecondary, ml: 1 }}
                onClick={() => { resetForm(); setShowForm(false); setBanner(null); }}
              >
                Cancel
              </Button>
            </Box>
          </>
        )}
      </Paper>

      <Paper sx={styles.sectionContainer}>
        <div style={styles.searchRow}>
          <Typography sx={styles.sectionTitle} style={{ margin: 0 }}>
            Existing Records ({filteredRecords.length})
          </Typography>
          <Box sx={{ display: 'flex', gap: 1.5, flexWrap: 'wrap' }}>
            <TextField
              select
              size="small"
              label="Filter by Sensor"
              value={filterSensorId}
              onChange={(e) => {
                const val = e.target.value;
                setFilterSensorId(val);
                fetchRecords(val);
              }}
              sx={{ minWidth: '220px' }}
              InputLabelProps={{ shrink: true }}
            >
              <MenuItem value="">All Sensors</MenuItem>
              {sensors.map((s) => (
                <MenuItem key={s.sensor_id} value={s.sensor_id}>
                  {s.label || s.sensor_model}
                </MenuItem>
              ))}
            </TextField>
            <TextField
              size="small"
              placeholder="Search by sensor, location, standard, status..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              sx={{ minWidth: '260px' }}
            />
          </Box>
        </div>

        <Box sx={{ overflowX: 'auto' }}>
          <Table>
            <TableHead sx={styles.tableHeader}>
              <TableRow>
                <TableCell>Sensor</TableCell>
                <TableCell>Type</TableCell>
                <TableCell>Date</TableCell>
                <TableCell>Location</TableCell>
                <TableCell>Reference Standard</TableCell>
                <TableCell>Std. Unc.</TableCell>
                <TableCell>k</TableCell>
                <TableCell>Exp. Unc.</TableCell>
                <TableCell>Status</TableCell>
                <TableCell>Actions</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {loading ? (
                <TableRow>
                  <TableCell colSpan={10}>
                    <Box sx={styles.loadingContainer}>
                      <CircularProgress />
                    </Box>
                  </TableCell>
                </TableRow>
              ) : loadError ? (
                <TableRow>
                  <TableCell colSpan={10} align="center" style={{ color: '#991b1b', padding: '24px' }}>
                    {loadError}
                  </TableCell>
                </TableRow>
              ) : filteredRecords.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={10} align="center" style={{ padding: '24px', color: '#6b7280' }}>
                    {records.length === 0
                      ? 'No calibration records yet. Click "Add Calibration" to create the first one.'
                      : 'No records match your search.'}
                  </TableCell>
                </TableRow>
              ) : (
                filteredRecords.map((row) => (
                  <TableRow key={row.calibration_id} sx={styles.tableRow}>
                    <TableCell>
                      <div style={{ fontWeight: 600, color: '#111827' }}>{formatSensorDisplay(row)}</div>
                      {row.system_label && (
                        <div style={{ fontSize: '11px', color: '#6b7280' }}>{row.system_label}</div>
                      )}
                    </TableCell>
                    <TableCell>{row.sensor_type || '—'}</TableCell>
                    <TableCell style={{ whiteSpace: 'nowrap' }}>
                      {row.performance_date ? String(row.performance_date).slice(0, 10) : '—'}
                    </TableCell>
                    <TableCell>{row.performance_location || '—'}</TableCell>
                    <TableCell>{row.reference_standard || '—'}</TableCell>
                    <TableCell>{row.standard_measurement_uncertainty ?? '—'}</TableCell>
                    <TableCell>{row.coverage_factor ?? '—'}</TableCell>
                    <TableCell>{row.expanded_measurement_uncertainty ?? '—'}</TableCell>
                    <TableCell>
                      <StatusBadge value={row.calibration_status} colorMap={CALIBRATION_STATUS_COLORS} />
                    </TableCell>
                    <TableCell style={{ whiteSpace: 'nowrap' }}>
                      <Button
                        size="small"
                        sx={{ ...styles.buttonSecondary, ...styles.actionButton }}
                        onClick={() => setViewRecord(row)}
                      >
                        View
                      </Button>
                      <Button
                        size="small"
                        sx={{ ...styles.buttonDccs, ...styles.actionButton }}
                        onClick={() => handleViewDccs(row.calibration_id)}
                      >
                        DCCS
                      </Button>
                      <Button
                        size="small"
                        sx={{ ...styles.buttonPrimary, ...styles.actionButton }}
                        onClick={() => handleEdit(row)}
                      >
                        Edit
                      </Button>
                      <Button
                        size="small"
                        sx={{ backgroundColor: '#dc2626', color: '#fff', ...styles.actionButton }}
                        onClick={() => handleDelete(row.calibration_id)}
                      >
                        Delete
                      </Button>
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </Box>
      </Paper>

      {/* View Details Dialog */}
      <Dialog open={!!viewRecord} onClose={() => setViewRecord(null)} maxWidth="sm" fullWidth>
        <DialogTitle sx={{ backgroundColor: '#1e3a8a', color: 'white' }}>
          Calibration Record — {viewRecord ? formatSensorDisplay(viewRecord) : ''}
        </DialogTitle>
        <DialogContent sx={{ mt: 2 }}>
          {viewRecord && (
            <Grid container spacing={1.5} sx={{ mt: 0.5 }}>
              {[
                ['Calibration ID', viewRecord.calibration_id],
                ['Sensor ID', viewRecord.sensor_id],
                ['Sensor Type', viewRecord.sensor_type],
                ['System', viewRecord.system_label],
                ['Performance Date', viewRecord.performance_date ? String(viewRecord.performance_date).slice(0, 10) : null],
                ['Location', viewRecord.performance_location],
                ['Latitude', viewRecord.latitude],
                ['Longitude', viewRecord.longitude],
                ['Reference Standard', viewRecord.reference_standard],
                ['Calibration Method', viewRecord.calibration_method],
                ['Standard Uncertainty', viewRecord.standard_measurement_uncertainty],
                ['Coverage Factor (k)', viewRecord.coverage_factor],
                ['Expanded Uncertainty', viewRecord.expanded_measurement_uncertainty],
                ['Distribution', viewRecord.distribution],
              ].map(([label, val]) => (
                <Grid size={6} key={label}>
                  <Typography style={{ fontSize: '12px', color: '#6b7280' }}>{label}</Typography>
                  <Typography style={{ fontSize: '13px', color: '#111827', wordBreak: 'break-word' }}>
                    {val !== null && val !== undefined && val !== '' ? String(val) : '—'}
                  </Typography>
                </Grid>
              ))}
              <Grid size={6}>
                <Typography style={{ fontSize: '12px', color: '#6b7280' }}>Calibration Status</Typography>
                <StatusBadge value={viewRecord.calibration_status} colorMap={CALIBRATION_STATUS_COLORS} />
              </Grid>
            </Grid>
          )}
        </DialogContent>
        <DialogActions>
          {viewRecord && (
            <Button
              sx={styles.buttonDccs}
              onClick={() => {
                const id = viewRecord.calibration_id;
                setViewRecord(null);
                handleViewDccs(id);
              }}
            >
              View DCCS JSON-LD
            </Button>
          )}
          <Button sx={styles.buttonSecondary} onClick={() => setViewRecord(null)}>Close</Button>
        </DialogActions>
      </Dialog>

      {/* DCCS JSON-LD Dialog */}
      <Dialog open={!!dccsDialog} onClose={() => setDccsDialog(null)} maxWidth="md" fullWidth>
        <DialogTitle sx={{ backgroundColor: '#0f766e', color: 'white' }}>
          DCCS JSON-LD Certificate Representation
        </DialogTitle>
        <DialogContent sx={{ mt: 2 }}>
          {dccsLoading ? (
            <Box sx={{ display: 'flex', justifyContent: 'center', p: 4 }}>
              <CircularProgress />
            </Box>
          ) : dccsDialog?.error ? (
            <Typography color="error">{dccsDialog.error}</Typography>
          ) : dccsDialog?.data ? (
            <pre
              style={{
                backgroundColor: '#f8fafc',
                border: '1px solid #e2e8f0',
                borderRadius: '6px',
                padding: '14px',
                fontSize: '12px',
                overflowX: 'auto',
                maxHeight: '420px',
              }}
            >
              {JSON.stringify(dccsDialog.data, null, 2)}
            </pre>
          ) : null}
        </DialogContent>
        <DialogActions>
          {dccsDialog?.data && (
            <Button sx={styles.buttonPrimary} onClick={handleDownloadDccs}>
              Download .jsonld
            </Button>
          )}
          <Button sx={styles.buttonSecondary} onClick={() => setDccsDialog(null)}>Close</Button>
        </DialogActions>
      </Dialog>
    </Box>
  );
};

export default Calibration;
