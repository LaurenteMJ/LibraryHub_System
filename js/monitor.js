document.addEventListener("DOMContentLoaded", () => {
    const cards = document.getElementById("monitor-cards");
    const chart = document.getElementById("hourly-chart");
    const topIps = document.getElementById("top-ips");
    const flags = document.getElementById("security-flags");
    const events = document.getElementById("recent-events");
    const filters = document.getElementById("event-filters");
    let timer;

    const cell = (row, value, label) => {
        const td = document.createElement("td");
        td.textContent = value == null ? "" : String(value);
        if (label) {
            td.dataset.label = label;
        }
        row.appendChild(td);
        return td;
    };

    const table = (container, headings, rows, emptyMessage) => {
        const tableElement = document.createElement("table");
        const head = document.createElement("thead");
        const headerRow = document.createElement("tr");
        headings.forEach((heading) => {
            const th = document.createElement("th");
            th.textContent = heading;
            headerRow.appendChild(th);
        });
        head.appendChild(headerRow);
        tableElement.appendChild(head);
        const body = document.createElement("tbody");
        rows.forEach((values) => {
            const row = document.createElement("tr");
            values.forEach((value, index) => cell(row, value, headings[index]));
            body.appendChild(row);
        });
        if (!rows.length) {
            const row = document.createElement("tr");
            const td = document.createElement("td");
            td.className = "table-empty";
            td.colSpan = headings.length;
            td.textContent = emptyMessage || "No records to show.";
            row.appendChild(td);
            body.appendChild(row);
        }
        tableElement.appendChild(body);
        container.replaceChildren(tableElement);
    };

    const render = (data) => {
        const labels = [
            ["Successful log-ins", data.summary.login_success],
            ["Failed log-ins", data.summary.login_failed],
            ["Accounts locked now", data.summary.accounts_locked],
            ["IPs blocked now", data.summary.ips_blocked],
            ["OTPs sent", data.summary.otps_sent],
            ["OTPs failed", data.summary.otps_failed],
            ["Alert emails sent", data.summary.alerts_sent],
        ];
        cards.classList.remove("is-loading");
        cards.setAttribute("aria-busy", "false");
        cards.replaceChildren();
        labels.forEach(([label, count]) => {
            const card = document.createElement("div");
            card.className = "summary-card";
            card.textContent = label;
            const value = document.createElement("strong");
            value.textContent = String(count);
            card.appendChild(value);
            cards.appendChild(card);
        });

        chart.replaceChildren();
        const totalFailures = data.hourly.reduce((sum, item) => sum + Number(item.count), 0);
        if (totalFailures === 0) {
            const empty = document.createElement("p");
            empty.className = "chart-empty";
            empty.textContent = "No failed log-ins in the last 24 hours. The hourly chart will fill in when activity is recorded.";
            chart.appendChild(empty);
        } else {
            const maximum = Math.max(1, ...data.hourly.map((item) => item.count));
            data.hourly.forEach((item) => {
                const row = document.createElement("div");
                row.className = "hourly-row";
                const label = document.createElement("span");
                label.textContent = item.hour;
                const bar = document.createElement("progress");
                bar.max = maximum;
                bar.value = item.count;
                bar.setAttribute("aria-label", `${item.hour}: ${item.count} failed log-ins`);
                const count = document.createElement("span");
                count.textContent = String(item.count);
                row.append(label, bar, count);
                chart.appendChild(row);
            });
        }
        table(topIps, ["IP Address", "Failures", "Blocked"], data.top_ips.map((item) => [
            item.ip_address, item.failures, Number(item.is_blocked) === 1 ? "Yes" : "No",
        ]), "No failed log-ins recorded in the last 24 hours.");
        table(flags, ["Pattern", "Target", "Severity", "Details"], data.flags.map((item) => [
            item.pattern_type, item.target, item.severity, item.details,
        ]), "No security flags detected. Monitoring is quiet.");
        table(events, ["Time", "Event", "Username", "IP", "User Agent", "Details"], data.events.map((item) => [
            item.created_at, item.event_type, item.username_typed, item.ip_address, item.user_agent, item.details,
        ]), "No events match the current filters.");
    };

    const load = () => {
        const query = new URLSearchParams(new FormData(filters));
        fetch(`monitor_data.php?${query}`, { headers: { Accept: "application/json" } })
            .then((response) => {
                if (!response.ok) throw new Error("Dashboard data is unavailable.");
                return response.json();
            })
            .then(render)
            .catch(() => {
                cards.classList.remove("is-loading");
                cards.setAttribute("aria-busy", "false");
                const message = document.createElement("p");
                message.className = "monitor-message";
                message.textContent = "Monitoring data is unavailable right now. Refresh the page to try again.";
                cards.replaceChildren(message);
                events.textContent = "Could not load monitoring data. Refresh the page and sign in again.";
            });
    };

    filters.addEventListener("submit", (event) => {
        event.preventDefault();
        window.clearInterval(timer);
        load();
        timer = window.setInterval(load, 60000);
    });
    load();
    timer = window.setInterval(load, 60000);
});
