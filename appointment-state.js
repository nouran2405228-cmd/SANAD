(() => {
  const initialStatuses = {
    'P-10482': 'completed',
    'P-10483': 'completed',
    'P-10484': 'postponed',
    'P-10485': 'completed',
    'P-10486': 'completed'
  };
  const validStatuses = new Set(['completed', 'postponed', 'cancelled']);
  const statuses = new Map(Object.entries(initialStatuses));
  const listeners = new Set();
  const channel = typeof BroadcastChannel === 'function'
    ? new BroadcastChannel('sanad-appointment-status')
    : null;
  const sharedAppointmentsKey = 'sanad_appointments';
  const sharedAppointmentsChannel = typeof BroadcastChannel === 'function'
    ? new BroadcastChannel('sanad-shared-appointments')
    : null;
  const appointmentListeners = new Set();
  const validSharedStatuses = new Set(['scheduled', 'completed', 'postponed', 'cancelled']);

  function validateSharedAppointments(appointments) {
    if (!Array.isArray(appointments) || appointments.some(appointment =>
      !appointment || typeof appointment.id !== 'string' ||
      typeof appointment.patient !== 'string' || typeof appointment.doctor !== 'string' ||
      typeof appointment.date !== 'string' || typeof appointment.time !== 'string' ||
      !validSharedStatuses.has(appointment.status)
    )) {
      throw new Error('Invalid shared appointment data.');
    }
    return appointments.map(appointment => ({ ...appointment }));
  }

  function readSharedAppointments() {
    const stored = localStorage.getItem(sharedAppointmentsKey);
    return stored === null ? [] : validateSharedAppointments(JSON.parse(stored));
  }

  let sharedAppointments = readSharedAppointments();
  function updateSharedAppointments(appointments, persist) {
    sharedAppointments = validateSharedAppointments(appointments);
    if (persist) localStorage.setItem(sharedAppointmentsKey, JSON.stringify(sharedAppointments));
    appointmentListeners.forEach(listener => listener(sharedAppointments.map(appointment => ({ ...appointment }))));
    if (persist) {
      sharedAppointmentsChannel?.postMessage({ type: 'appointments', appointments: sharedAppointments });
    }
  }

  if (sharedAppointmentsChannel) {
    sharedAppointmentsChannel.addEventListener('message', event => {
      if (event.data?.type === 'appointments') updateSharedAppointments(event.data.appointments, false);
    });
  }
  window.addEventListener('storage', event => {
    if (event.key === sharedAppointmentsKey) updateSharedAppointments(readSharedAppointments(), false);
  });

  window.SANAD_SHARED_APPOINTMENTS = {
    list() {
      return sharedAppointments.map(appointment => ({ ...appointment }));
    },
    save(appointment) {
      const next = sharedAppointments.filter(item => item.id !== appointment.id);
      next.push(appointment);
      updateSharedAppointments(next, true);
    },
    remove(id) {
      updateSharedAppointments(sharedAppointments.filter(appointment => appointment.id !== id), true);
    },
    subscribe(listener) {
      appointmentListeners.add(listener);
      return () => appointmentListeners.delete(listener);
    }
  };

  function applyStatus(patientId, status) {
    if (!Object.hasOwn(initialStatuses, patientId) || !validStatuses.has(status)) return;
    statuses.set(patientId, status);
    listeners.forEach(listener => listener(patientId, status));
  }

  if (channel) {
    channel.addEventListener('message', event => {
      const message = event.data;
      if (message?.type === 'status' && message.patientId && message.status) {
        applyStatus(message.patientId, message.status);
      } else if (message?.type === 'snapshot-request') {
        channel.postMessage({ type: 'snapshot', statuses: Object.fromEntries(statuses) });
      } else if (message?.type === 'snapshot' && message.statuses) {
        Object.entries(message.statuses).forEach(([patientId, status]) => applyStatus(patientId, status));
      }
    });
    channel.postMessage({ type: 'snapshot-request' });
  }

  window.SANAD_APPOINTMENT_STATUS = {
    get(patientId) {
      return statuses.get(patientId) || 'completed';
    },
    set(patientId, status) {
      if (!Object.hasOwn(initialStatuses, patientId) || !validStatuses.has(status)) {
        throw new Error('Invalid appointment status update.');
      }
      applyStatus(patientId, status);
      channel?.postMessage({ type: 'status', patientId, status });
    },
    subscribe(listener) {
      listeners.add(listener);
      return () => listeners.delete(listener);
    }
  };
})();
