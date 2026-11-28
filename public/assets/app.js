const visitType = document.querySelector('select[name="kind"]');
const appointment = document.querySelector('input[name="appointment"]');
if (visitType && appointment) {
    const syncAppointment = () => {
        const scheduled = visitType.value === 'scheduled';
        appointment.required = scheduled;
        appointment.disabled = !scheduled;
    };
    visitType.addEventListener('change', syncAppointment);
    syncAppointment();
}
