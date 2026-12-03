(function (root) {
    'use strict';

    const dayMs = 86400000;
    const parisDate = new Intl.DateTimeFormat('fr-FR', {
        year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'Europe/Paris'
    });
    const displayDate = new Intl.DateTimeFormat('fr-FR', {
        year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC'
    });

    function today(now = new Date()) {
        const parts = Object.fromEntries(parisDate.formatToParts(now).map(part => [part.type, part.value]));
        return parts.year.padStart(4, '0') + '-' + parts.month + '-' + parts.day;
    }

    function day(value) {
        if (typeof value !== 'string' || !/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(value) || value.startsWith('0000')) return null;
        const date = new Date(value + 'T00:00:00Z');
        return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value ? date : null;
    }

    function schedule(device, current = today()) {
        const last = day(device.lastCharge);
        const now = day(current);
        const cycle = ((typeof device.cycle === 'string' && /^[1-9][0-9]*$/.test(device.cycle))
            || Number.isInteger(device.cycle)) ? Number(device.cycle) : 0;
        const next = last && cycle > 0 && cycle <= 36500 ? new Date(last.getTime() + cycle * dayMs) : null;
        const valid = next && next.getUTCFullYear() <= 9999;
        const daysUntil = valid ? (next - now) / dayMs : null;
        return {
            ...device,
            nextCharge: valid ? next.toISOString().slice(0, 10) : null,
            daysSince: last ? (now - last) / dayMs : null,
            daysUntil,
            status: daysUntil === null ? 'UNSCHEDULED' : daysUntil < 0 ? 'OVERDUE' : daysUntil <= 7 ? 'WARNING' : 'OK'
        };
    }

    function format(value) {
        const date = day(value);
        return date ? displayDate.format(date) : 'À renseigner';
    }

    const dates = { today, schedule, format };
    if (typeof module === 'object' && module.exports) module.exports = dates;
    else root.BattDates = dates;
})(globalThis);
