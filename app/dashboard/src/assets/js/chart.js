/**
 * Petitstats time-series chart, drawn by Apache ECharts.
 * Renders time-series data as a line/area chart or vertical bars.
 * Features:
 * - Smooth curves with a gradient fill for all active series
 * - Cohesive shared Y-axis scaling
 * - Multi-series synchronized crosshair and anchor dots
 * - Rich unified hover tooltip with color badges (our own HTML, so it can be pinned and clicked)
 * - Toggleable series visibility
 * - Optional notes pinned to slots (`annotations` option): a marker floating above the
 *   curve on a thin stem, a hover bubble, and a "+" at the top of the hovered slot to add one.
 *   They can be hidden (setAnnotationsVisible) without being deleted.
 * - Optional money bars (`money` option): wide bars behind the curves on a line chart, a bar
 *   of their own beside the traffic on a bar chart, on their own axis on the right
 */

const CHART_FONT = 'Geist, Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
// Gap between a note marker and the point it is about, and from the top of the plot.
const NOTE_LIFT = 22;
const CHART_AXIS_TEXT = '#9aa2b1';
const CHART_GRID = '#e9ecf1';

class PetitstatsChart {
    constructor(containerId, tooltipId, options = {}) {
        this.container = document.getElementById(containerId);
        this.tooltip = document.getElementById(tooltipId);
        if (!this.container || !window.echarts) return;

        this.chart = echarts.init(this.container, null, { renderer: 'svg' });
        this.data = [];
        this.hoveredIndex = -1;
        this.lockedIndex = null;
        this.chartType = options.chartType === 'bar' ? 'bar' : 'line';
        this.onPointClick = typeof options.onPointClick === 'function'
            ? options.onPointClick
            : null;
        this.onTooltipMetricClick = typeof options.onTooltipMetricClick === 'function'
            ? options.onTooltipMetricClick
            : null;
        this.sortTooltipMetrics = options.sortTooltipMetrics === true;
        this.hideZeroTooltipMetrics = options.hideZeroTooltipMetrics === true;
        this.lockTooltipOnClick = options.lockTooltipOnClick === true;
        this.highlightAnomalies = options.highlightAnomalies === true;
        // Lighter look for small multi-line charts: dashed grid, no dot on the last point.
        this.gridLines = options.gridLines || 3;
        this.gridDash = options.gridDash || [];
        this.markLastPoint = options.markLastPoint !== false;
        // Add the forecast of the slot after the one under way (`next`), dashed or hatched.
        this.showForecast = options.showForecast === true;
        // The Y axis goes at least this high, so that a handful of events does not fill the chart.
        this.minScale = options.minScale || 8;
        // { icon(note), bubble(notes, item), onOpen(notes, item, index, anchor), onAdd(item, index, anchor) }
        this.annotationOptions = options.annotations || null;
        this.highlightedIndex = null;
        this.annotations = [];
        this.annotationsVisible = options.annotationsVisible !== false;
        // { key, label, color, format(value), axisFormat(value), details(item) → [[label, text]] }
        this.money = options.money || null;
        // (key, item) → HTML shown under a metric of the tooltip, such as its new and returning visitors.
        this.metricDetail = typeof options.metricDetail === 'function' ? options.metricDetail : null;
        this.moneyVisible = true;

        const defaultSeriesConfig = {
            pageviews: {
                key: 'pageviews',
                label: 'Views',
                singular: 'view',
                color: '#4c8dff', // Blue
                gradientStart: 'rgba(76, 141, 255, 0.24)',
                gradientEnd: 'rgba(76, 141, 255, 0.03)',
                lineWidth: 2.5
            },
            visitors: {
                key: 'visitors',
                label: 'Visitors',
                singular: 'visitor',
                color: '#9b7bff', // Violet
                gradientStart: 'rgba(155, 123, 255, 0.22)',
                gradientEnd: 'rgba(155, 123, 255, 0.02)',
                lineWidth: 2.25
            },
            sessions: {
                key: 'sessions',
                label: 'Visits',
                singular: 'visit',
                color: '#06b6d4', // Cyan
                gradientStart: 'rgba(6, 182, 212, 0.10)',
                gradientEnd: 'rgba(6, 182, 212, 0.00)',
                lineWidth: 2.0
            },
            events: {
                key: 'events',
                label: 'Events',
                singular: 'event',
                color: '#f59e0b', // Amber / Orange
                gradientStart: 'rgba(245, 158, 11, 0.20)',
                gradientEnd: 'rgba(245, 158, 11, 0.00)',
                lineWidth: 2.25
            }
        };

        this.seriesConfig = Object.assign({}, defaultSeriesConfig, options.seriesConfig || {});
        const initialSeries = options.activeSeries || (options.seriesConfig ? Object.keys(options.seriesConfig) : ['pageviews', 'visitors', 'sessions']);
        this.activeSeries = new Set(initialSeries.filter(k => this.seriesConfig[k]));

        if (this.tooltip && this.onTooltipMetricClick) {
            this.tooltip.classList.add('is-interactive');
            this.tooltip.addEventListener('mouseenter', () => clearTimeout(this.tooltipHideTimer));
            this.tooltip.addEventListener('mouseleave', () => this.hideTooltip());
        }

        this.initEvents();
        if (this.annotationOptions) this.initAnnotationLayer();
        // Pages start hidden: the chart gets its real size once its tab is shown.
        new ResizeObserver(() => this.resize()).observe(this.container);
    }

    setData(data, activeSeries = null) {
        this.data = data || [];
        const next = this.data[this.data.length - 1]?.next;
        if (this.showForecast && next) {
            this.data = [...this.data, { ...next, is_forecast: true }];
        }
        if (activeSeries) {
            this.activeSeries = new Set(Array.isArray(activeSeries) ? activeSeries : [activeSeries]);
        }
        this.hoveredIndex = -1;
        this.lockedIndex = null;
        if (this.tooltip) {
            this.tooltip.classList.remove('visible');
        }
        this.draw();
    }

    toggleSeries(seriesKey) {
        if (!this.seriesConfig[seriesKey]) return;

        // If it is the only active one, don't uncheck (keep at least 1)
        if (this.activeSeries.has(seriesKey) && this.activeSeries.size === 1) {
            return;
        }

        if (this.activeSeries.has(seriesKey)) {
            this.activeSeries.delete(seriesKey);
        } else {
            this.activeSeries.add(seriesKey);
        }

        this.hoveredIndex = -1;
        if (this.tooltip) {
            this.tooltip.classList.remove('visible');
        }
        this.draw();
    }

    isSeriesActive(seriesKey) {
        if (this.money && seriesKey === this.money.key) return this.moneyVisible;
        return this.activeSeries.has(seriesKey);
    }

    /** Shows or hides the money bars, which are not one of the traffic series. */
    toggleMoney() {
        if (!this.money) return;
        this.moneyVisible = !this.moneyVisible;
        this.hoveredIndex = -1;
        if (this.tooltip) this.tooltip.classList.remove('visible');
        this.draw();
    }

    /** Whether the money bars are drawn: shown, and some money in the period. */
    hasMoney() {
        return Boolean(this.money && this.moneyVisible
            && this.data.some(item => !item.is_forecast && Number(item[this.money.key]) > 0));
    }

    setMetric(metric) {
        // Fallback for single metric selection or all
        if (metric === 'all') {
            this.activeSeries = new Set(['pageviews', 'visitors', 'sessions']);
        } else if (this.seriesConfig[metric]) {
            this.activeSeries = new Set([metric]);
        }
        this.draw();
    }

    setChartType(chartType) {
        if (!['line', 'bar'].includes(chartType)) return;
        this.chartType = chartType;
        this.hoveredIndex = -1;
        if (this.tooltip) this.tooltip.classList.remove('visible');
        this.draw();
    }

    resize() {
        if (!this.chart) return;
        this.chart.resize();
        this.placeAnnotations();
    }

    initEvents() {
        // The built-in tooltip only drives the crosshair: ours is HTML so it can be pinned and clicked.
        this.chart.on('updateAxisPointer', (event) => {
            // Moved by highlightSlot: the slot is shown, its "+" or marker says the rest.
            if (this.lockedIndex !== null || this.highlightedIndex !== null) return;
            const axis = event.axesInfo?.find(info => info.axisDim === 'x' && info.axisIndex === 0) || event.axesInfo?.[0];
            const index = axis?.value;
            if (!Number.isInteger(index) || !this.data[index]) return;
            clearTimeout(this.tooltipHideTimer);
            this.hoveredIndex = index;
            this.updateTooltip(index);
            this.showAddButton(index);
        });

        const zr = this.chart.getZr();
        zr.on('click', (e) => {
            if (!this.data?.length) return;
            const index = this.getIndexAtPixel(e.offsetX);
            const item = this.data[index];
            if (!item || item.is_forecast) return;
            if (this.lockTooltipOnClick) this.lockTooltip(index);
            else if (this.onPointClick) this.onPointClick(item, index);
        });

        zr.on('globalout', () => {
            this.hideAddButton();
            if (this.lockedIndex !== null) return;
            if (this.onTooltipMetricClick) {
                clearTimeout(this.tooltipHideTimer);
                this.tooltipHideTimer = setTimeout(() => this.hideTooltip(), 120);
            } else {
                this.hideTooltip();
            }
        });
    }

    hideTooltip() {
        if (this.lockedIndex !== null) return;
        this.hoveredIndex = -1;
        if (this.tooltip) this.tooltip.classList.remove('visible');
        this.chart?.dispatchAction({ type: 'hideTip' });
    }

    lockTooltip(index) {
        if (!this.data[index]) return;
        clearTimeout(this.tooltipHideTimer);
        this.lockedIndex = index;
        this.hoveredIndex = index;
        // Keep the crosshair on the pinned point while the mouse moves elsewhere.
        this.chart.setOption({ tooltip: { triggerOn: 'none' } });
        this.chart.dispatchAction({ type: 'showTip', seriesIndex: 0, dataIndex: index });
        this.updateTooltip(index);
    }

    unlockTooltip() {
        this.lockedIndex = null;
        this.hoveredIndex = -1;
        if (this.tooltip) this.tooltip.classList.remove('visible');
        this.chart.setOption({ tooltip: { triggerOn: 'mousemove|click' } });
        this.chart.dispatchAction({ type: 'hideTip' });
    }

    isAnomalousPoint(seriesKey, value, index) {
        if (!this.highlightAnomalies || value < 5) return false;
        // Compare against the preceding week, including zero days. This makes
        // a jump such as 0 → 80 visible even for a frequently used event.
        const values = this.data.slice(Math.max(0, index - 7), index)
            .map((point) => Number(point[seriesKey]) || 0)
            .sort((left, right) => left - right);
        if (values.length < 4) return false;
        const middle = Math.floor(values.length / 2);
        const median = values.length % 2 ? values[middle] : (values[middle - 1] + values[middle]) / 2;
        if (median === 0) return value >= 5;
        return value >= median * 3;
    }

    /** The nearest point to a horizontal position, between the first and last points' positions. */
    getIndexAtPixel(x) {
        const last = this.data.length - 1;
        if (last < 1) return 0;
        const first = this.chart.convertToPixel({ xAxisIndex: 0 }, 0);
        const end = this.chart.convertToPixel({ xAxisIndex: 0 }, last);
        const index = Math.round(((x - first) / (end - first)) * last);
        return Math.max(0, Math.min(last, index));
    }

    /** Series to draw, background first: visitors are a subset of views, so they go in front. */
    renderOrder() {
        const preferredOrder = ['pageviews', 'events', 'sessions', 'visitors'];
        const order = preferredOrder.filter(k => this.activeSeries.has(k) && this.seriesConfig[k]);
        Object.keys(this.seriesConfig).forEach(k => {
            if (this.activeSeries.has(k) && !order.includes(k)) order.push(k);
        });
        return order;
    }

    /** The forecast point, after the slot under way, when there is one. */
    forecastPoint() {
        const index = this.data.length - 1;
        const item = this.data[index];
        return index >= 2 && item?.is_forecast ? { index, item } : null;
    }

    /** "hour", "day" or "week": the length of one slot. */
    slotUnit(item) {
        const hours = Number(item?.interval_hours) || 24;
        return hours <= 1 ? 'hour' : hours >= 168 ? 'week' : 'day';
    }

    static withAlpha(hex, alpha) {
        const value = parseInt(String(hex).replace('#', ''), 16);
        return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
    }

    /** About `gridLines` steps of 1, 2, 2.5 or 5 × 10ⁿ, so that grid lines fall on round counts. */
    scale() {
        const values = [];
        this.activeSeries.forEach(k => {
            this.data.forEach(d => values.push(Number(d[k]) || 0));
        });
        const maxVal = Math.max(...values, this.minScale);
        const raw = maxVal / this.gridLines;
        const magnitude = 10 ** Math.floor(Math.log10(raw));
        // Counts are whole numbers: no 2.5 step below 10.
        const factors = magnitude >= 10 ? [1, 2, 2.5, 5, 10] : [1, 2, 5, 10];
        const step = Math.max(1, factors.find(f => f * magnitude >= raw) * magnitude);
        return { max: Math.ceil(maxVal / step) * step, step };
    }

    /**
     * The scale of the money axis: as many steps as the traffic axis, so that
     * both share its grid lines, and high enough that the bars stay in the
     * lower two thirds of the chart, under the curves and their notes.
     */
    moneyScale(steps) {
        const top = Math.max(...this.data.map(item => Number(item[this.money.key]) || 0), 1) * 1.35;
        const raw = top / steps;
        const magnitude = 10 ** Math.floor(Math.log10(raw));
        const step = [1, 2, 2.5, 5, 10].find(f => f * magnitude >= raw) * magnitude;
        return { max: step * steps, step };
    }

    updateTooltip(index) {
        if (!this.tooltip || index < 0 || !this.data[index]) return;
        const item = this.data[index];
        const dateStr = item.full_label || item.label || '';

        // Build list of metrics for all active series
        const seriesKeys = Object.keys(this.seriesConfig).filter(k => this.activeSeries.has(k));
        if (this.sortTooltipMetrics) {
            seriesKeys.sort((left, right) => {
                const difference = (Number(item[right]) || 0) - (Number(item[left]) || 0);
                return difference || this.seriesConfig[left].label.localeCompare(this.seriesConfig[right].label);
            });
        }

        const isForecast = item.is_forecast === true;
        const visibleSeriesKeys = this.hideZeroTooltipMetrics
            ? seriesKeys.filter(key => (Number(item[key]) || 0) > 0)
            : seriesKeys;
        const metricsHtml = visibleSeriesKeys.map(key => {
            const cfg = this.seriesConfig[key];
            const val = Number(item[key]) || 0;
            const tag = this.onTooltipMetricClick ? 'button' : 'div';
            const isAnomaly = this.isAnomalousPoint(key, val, index);
            return `
                <${tag} class="chart-tooltip-metric${this.onTooltipMetricClick ? ' is-actionable' : ''}" ${this.onTooltipMetricClick ? `data-tooltip-series="${key}" type="button"` : ''}>
                    <span class="chart-tooltip-dot" style="background: ${cfg.color};"></span>
                    <span class="chart-tooltip-name">${cfg.label}</span>
                    ${isAnomaly ? '<span class="chart-tooltip-anomaly" title="Unusual peak: at least 3× the median for this event">!</span>' : ''}
                    <span class="chart-tooltip-val">${isForecast ? '~' : ''}${cfg.format ? cfg.format(val) : val.toLocaleString()}</span>
                </${tag}>
                ${!isForecast && this.metricDetail ? this.metricDetail(key, item) || '' : ''}
            `;
        }).join('');
        const isLocked = this.lockedIndex === index;
        const unit = this.slotUnit(item);
        const forecastNote = isForecast
            ? `<div class="chart-tooltip-forecast-note">At the pace of the previous ${unit}</div>`
            : '';
        const badge = isLocked
            ? '<span class="chart-tooltip-pinned">Pinned</span>'
            : isForecast
                ? '<span class="chart-tooltip-pinned is-forecast">Forecast</span>'
                : item.in_progress ? '<span class="chart-tooltip-pinned is-progress">So far</span>' : '';

        this.tooltip.innerHTML = `
            <div class="chart-tooltip-date"><span class="chart-tooltip-date-text">${dateStr}</span>${badge}</div>
            <div class="chart-tooltip-metrics-list">${metricsHtml}</div>
            ${isForecast ? '' : this.moneyTooltip(item)}
            ${forecastNote}
            ${isForecast ? '' : isLocked && this.onPointClick ? `<div class="chart-tooltip-actions"><button type="button" data-tooltip-action="sessions">View sessions for this ${unit === 'hour' ? 'hour' : 'day'}</button><button type="button" class="chart-tooltip-unpin" data-tooltip-action="unpin" aria-label="Unpin tooltip">×</button></div>` : (this.onTooltipMetricClick ? '<div class="chart-tooltip-hint">Click the graph to pin this list, then select an event</div>' : (this.onPointClick ? '<div class="chart-tooltip-hint">Click to view sessions</div>' : ''))}
        `;
        if (this.onTooltipMetricClick) {
            this.tooltip.querySelectorAll('[data-tooltip-series]').forEach((button) => {
                button.addEventListener('click', (event) => {
                    event.stopPropagation();
                    this.onTooltipMetricClick(item, button.dataset.tooltipSeries, index);
                });
            });
        }
        this.tooltip.querySelector('[data-tooltip-action="sessions"]')?.addEventListener('click', () => this.onPointClick(item, index));
        this.tooltip.querySelector('[data-tooltip-action="unpin"]')?.addEventListener('click', () => this.unlockTooltip());

        // Place it beside the highest point among active series at this index.
        const topValAtIndex = Math.max(...seriesKeys.map(k => Number(item[k]) || 0), 0);
        const [pointX, pointY] = this.chart.convertToPixel({ gridIndex: 0 }, [index, topValAtIndex]);
        const width = this.container.clientWidth;
        const height = this.container.clientHeight;

        // Keep the tooltip beside the selected point. The left-side fallback
        // prevents it from being clipped for the final points in the chart.
        const gap = 14;
        const tooltipWidth = this.tooltip.offsetWidth;
        const tooltipHeight = this.tooltip.offsetHeight;
        const canOpenRight = pointX + gap + tooltipWidth <= width - 4;
        const left = canOpenRight
            ? pointX + gap
            : Math.max(4, pointX - gap - tooltipWidth);
        const top = Math.max(4, Math.min(pointY - tooltipHeight / 2, height - tooltipHeight - 4));
        this.tooltip.style.left = `${left}px`;
        this.tooltip.style.top = `${top}px`;
        this.tooltip.style.transform = 'none';

        this.tooltip.classList.add('visible');
    }

    /** The money of a slot under its traffic, with what the overview adds (orders, conversion…). */
    moneyTooltip(item) {
        if (!this.hasMoney()) return '';
        const cfg = this.money;
        const value = Number(item[cfg.key]) || 0;
        const details = value > 0 && cfg.details ? cfg.details(item) : [];
        return `
            <div class="chart-tooltip-money">
                <div class="chart-tooltip-metric">
                    <span class="chart-tooltip-dot" style="background: ${cfg.color};"></span>
                    <span class="chart-tooltip-name">${cfg.label}</span>
                    <span class="chart-tooltip-val">${cfg.format ? cfg.format(value) : value.toLocaleString()}</span>
                </div>
                ${details.length ? `<dl class="chart-tooltip-details">${details.map(([label, text]) => `<div><dt>${label}</dt><dd>${text}</dd></div>`).join('')}</dl>` : ''}
            </div>`;
    }

    /**
     * Money per slot. On a line chart, wide soft bars behind the curves (the curves stay
     * readable through them). On a bar chart, a bar of its own beside the traffic bar.
     */
    moneySeries(isBar) {
        const cfg = this.money;
        const fill = new echarts.graphic.LinearGradient(0, 0, 0, 1, [
            { offset: 0, color: PetitstatsChart.withAlpha(cfg.color, isBar ? 0.95 : 0.62) },
            { offset: 1, color: PetitstatsChart.withAlpha(cfg.color, isBar ? 0.72 : 0.30) },
        ]);
        return {
            name: cfg.label,
            type: 'bar',
            yAxisIndex: 1,
            z: 1,
            // On the line chart, the first and last slots sit on the edges of the plot.
            clip: false,
            data: this.data.map(item => (item.is_forecast || !(Number(item[cfg.key]) > 0) ? '-' : Number(item[cfg.key]))),
            ...(isBar ? {} : { barWidth: '52%', barMaxWidth: 44 }),
            itemStyle: {
                color: fill,
                borderRadius: isBar ? [5, 5, 1, 1] : [7, 7, 2, 2],
                borderColor: PetitstatsChart.withAlpha(cfg.color, isBar ? 0 : 0.55),
                borderWidth: isBar ? 0 : 1,
            },
            emphasis: { disabled: true },
        };
    }

    lineSeries(key, z) {
        const cfg = this.seriesConfig[key];
        const forecast = this.forecastPoint();
        const values = this.data.map(item => Number(item[key]) || 0);
        const last = values.length - 1;
        const dot = { color: '#ffffff', borderColor: cfg.color, borderWidth: 2.5 };
        // With a forecast, the real data ends one point earlier, on the slot under way.
        const lastReal = forecast ? last - 1 : last;
        const solid = {
            name: cfg.label,
            type: 'line',
            z,
            data: forecast ? values.map((value, i) => (i === last ? '-' : value)) : values,
            smooth: 0.3,
            // Stay above the floor between two points, as counts never go below zero.
            smoothMonotone: 'x',
            showSymbol: false,
            symbol: 'circle',
            symbolSize: 9,
            itemStyle: dot,
            lineStyle: {
                color: cfg.color,
                width: cfg.lineWidth,
                cap: 'round',
                join: 'round',
                shadowColor: PetitstatsChart.withAlpha(cfg.color, 0.35),
                shadowBlur: 10,
                shadowOffsetY: 5,
            },
            areaStyle: {
                color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                    { offset: 0, color: cfg.gradientStart },
                    { offset: 0.7, color: cfg.gradientEnd },
                    { offset: 1, color: 'rgba(255, 255, 255, 0)' },
                ]),
            },
            emphasis: { disabled: true },
            markPoint: this.markLastPoint && values.length > 3 ? {
                silent: true,
                symbol: 'circle',
                symbolSize: 9,
                itemStyle: dot,
                label: { show: false },
                animation: false,
                data: [
                    { coord: [lastReal, values[lastReal]] },
                    ...(forecast ? [{ coord: [last, values[last]], itemStyle: { ...dot, borderType: [2, 2] } }] : []),
                ],
            } : undefined,
        };
        if (!forecast) return [solid];

        const dashed = {
            name: `${cfg.label} (forecast)`,
            type: 'line',
            z,
            silent: true,
            data: values.map((value, i) => (i >= lastReal ? value : '-')),
            showSymbol: false,
            lineStyle: { color: cfg.color, width: cfg.lineWidth, type: [5, 5], cap: 'round' },
            areaStyle: { color: PetitstatsChart.withAlpha(cfg.color, 0.07) },
            emphasis: { disabled: true },
        };
        return [solid, dashed];
    }

    /**
     * Traffic bars of one metric. Metrics share one slot, drawn on top of each other
     * (`overlap`), unless `values` stacks them: then the slot has room for the money bar.
     */
    barSeries(key, z, values = null) {
        const cfg = this.seriesConfig[key];
        const forecast = this.forecastPoint();
        const value = (item, i) => (values ? values[i] : Number(item[key]) || 0);
        const top = new echarts.graphic.LinearGradient(0, 0, 0, 1, [
            { offset: 0, color: cfg.color },
            { offset: 1, color: PetitstatsChart.withAlpha(cfg.color, 0.78) },
        ]);
        const bar = {
            name: cfg.label,
            type: 'bar',
            z,
            data: this.data.map((item, i) => (i === forecast?.index ? '-' : value(item, i))),
            ...(values ? { stack: 'traffic' } : { barGap: '-100%' }),
            barCategoryGap: values ? '30%' : '28%',
            barMaxWidth: values ? 40 : 96,
            itemStyle: { color: top, borderRadius: values ? 0 : [6, 6, 0, 0] },
            emphasis: { disabled: true },
        };
        if (!forecast) return [bar];

        // The slot that has not started: a hatched bar.
        const expected = {
            ...bar,
            name: `${cfg.label} (forecast)`,
            z,
            silent: true,
            data: this.data.map((item, i) => (i === forecast.index ? value(item, i) : '-')),
            itemStyle: {
                color: PetitstatsChart.withAlpha(cfg.color, 0.08),
                borderColor: PetitstatsChart.withAlpha(cfg.color, 0.7),
                borderWidth: 1,
                borderType: [3, 3],
                borderRadius: values ? 0 : [6, 6, 0, 0],
                decal: {
                    symbol: 'rect',
                    symbolSize: 1,
                    dashArrayX: [1, 0],
                    dashArrayY: [2, 5],
                    rotation: -Math.PI / 4,
                    color: PetitstatsChart.withAlpha(cfg.color, 0.45),
                },
            },
        };
        return [bar, expected];
    }

    /**
     * Bars of all the metrics, stacked when the money needs its own place in the slot.
     * Metrics are nested (visitors are among the views): each layer is the part a
     * metric adds to the one in front of it, so the stack looks like the overlap.
     */
    trafficBars(stacked) {
        const order = this.renderOrder();
        if (!stacked) return order.flatMap((key, i) => this.barSeries(key, 2 * i + 2));
        const front = [...order].reverse();
        return front.flatMap((key, i) => {
            const inner = front[i - 1];
            const values = this.data.map(item => Math.max(0, (Number(item[key]) || 0) - (inner ? Number(item[inner]) || 0 : 0)));
            const series = this.barSeries(key, 2 * i + 2, values);
            // Only the top of the stack is rounded.
            if (i === front.length - 1) series.forEach(item => { item.itemStyle = { ...item.itemStyle, borderRadius: [6, 6, 0, 0] }; });
            return series;
        });
    }

    draw() {
        if (!this.chart) return;
        const isBar = this.chartType === 'bar';
        const isEmpty = !this.data || this.data.length === 0;
        const { max, step } = this.scale();
        this.yMax = max;
        const axisText = { color: CHART_AXIS_TEXT, fontSize: 11, fontFamily: CHART_FONT };
        const money = !isEmpty && this.hasMoney() ? this.moneyScale(Math.round(max / step)) : null;
        // On a phone the plot needs the width: the money axis is left out, its amounts stay in the tooltip.
        const narrow = this.container.clientWidth < 500;
        const xAxis = {
            type: 'category',
            data: this.data.map(item => item.label || ''),
            boundaryGap: isBar,
            show: !isEmpty,
            axisLine: { lineStyle: { color: '#e3e6eb' } },
            axisTick: { show: false },
            axisLabel: { ...axisText, margin: 12, hideOverlap: true },
        };
        const yAxis = {
            type: 'value',
            min: 0,
            max,
            interval: step,
            show: !isEmpty,
            // Room for half of the first money bar, which sits on the axis of a line chart.
            axisLabel: { ...axisText, margin: money && !isBar ? 26 : 10, formatter: (value) => Math.round(value).toLocaleString() },
            splitLine: {
                lineStyle: {
                    color: CHART_GRID,
                    type: this.gridDash.length ? this.gridDash : [3, 4],
                },
            },
        };
        const traffic = isEmpty ? [] : this.withAnnotationLines(isBar
            ? this.trafficBars(Boolean(money))
            : this.renderOrder().flatMap((key, i) => this.lineSeries(key, 2 * i + 2)));

        this.chart.setOption({
            animationDuration: 500,
            animationDurationUpdate: 300,
            textStyle: { fontFamily: CHART_FONT },
            grid: { left: narrow ? 0 : 8, right: narrow ? 6 : 16, top: this.annotationOptions ? 28 : 16, bottom: 4, containLabel: true },
            title: {
                show: isEmpty,
                text: 'No data available for this period',
                left: 'center',
                top: 'middle',
                textStyle: { color: CHART_AXIS_TEXT, fontSize: 13, fontWeight: 'normal', fontFamily: CHART_FONT },
            },
            tooltip: {
                show: !isEmpty,
                trigger: 'axis',
                showContent: false,
                triggerOn: this.lockedIndex === null ? 'mousemove|click' : 'none',
                axisPointer: isBar
                    ? { type: 'shadow', shadowStyle: { color: 'rgba(15, 23, 42, 0.045)' } }
                    : { type: 'line', lineStyle: { color: '#aab2bf', width: 1, type: [3, 3] } },
            },
            xAxis,
            yAxis: money ? [yAxis, {
                type: 'value',
                position: 'right',
                min: 0,
                max: money.max,
                interval: money.step,
                axisLabel: { ...axisText, show: !narrow, color: PetitstatsChart.withAlpha(this.money.color, 0.85), formatter: (value) => (this.money.axisFormat || this.money.format || String)(value) },
                splitLine: { show: false },
            }] : yAxis,
            series: money ? [...traffic, this.moneySeries(isBar)] : traffic,
        }, { notMerge: true });
        this.placeAnnotations();
    }

    /* ── Notes pinned to slots ─────────────────────────────────────────── */

    /** Notes to show, each with a `timestamp` in Unix seconds. */
    setAnnotations(annotations) {
        this.annotations = Array.isArray(annotations) ? annotations : [];
        this.draw();
    }

    /** Shows or hides the notes, which stay saved. */
    setAnnotationsVisible(visible) {
        this.annotationsVisible = Boolean(visible);
        this.draw();
    }

    /**
     * The notes of each slot, by slot index. A note belongs to the slot that
     * starts at or before it and ends after it; the forecast slot has none.
     */
    annotationGroups() {
        const groups = new Map();
        if (!this.annotationOptions || !this.annotationsVisible || !this.data.length) return groups;
        const slots = this.data.filter(item => !item.is_forecast);
        for (const note of this.annotations) {
            const time = Number(note.timestamp);
            if (!Number.isFinite(time)) continue;
            for (let i = slots.length - 1; i >= 0; i--) {
                const start = Number(slots[i].timestamp);
                const end = start + (Number(slots[i].interval_hours) || 24) * 3600;
                if (time >= start && time < end) {
                    if (!groups.has(i)) groups.set(i, []);
                    groups.get(i).push(note);
                    break;
                }
                if (time >= end) break;
            }
        }
        return groups;
    }

    /** The highest value drawn in a slot, where its notes and the tooltip are anchored. */
    topValue(index) {
        const item = this.data[index];
        if (!item) return 0;
        return Math.max(...[...this.activeSeries].map(k => Number(item[k]) || 0), 0);
    }

    /** A thin stem from the axis up to each note marker, drawn behind the curves. */
    withAnnotationLines(series) {
        const groups = this.annotationGroups();
        if (!groups.size || !series.length) return series;
        series[0] = {
            ...series[0],
            markLine: {
                silent: true,
                symbol: ['none', 'circle'],
                symbolSize: 5,
                animation: false,
                label: { show: false },
                lineStyle: { color: '#8792a4', width: 1, type: [2, 3], opacity: 0.55 },
                data: [...groups.keys()].map(index => [
                    { coord: [index, 0] },
                    { coord: [index, this.topValue(index)], itemStyle: { color: '#8792a4' } },
                ]),
            },
        };
        return series;
    }

    initAnnotationLayer() {
        const wrapper = this.container.parentElement;
        this.annotationLayer = document.createElement('div');
        this.annotationLayer.className = 'chart-annotation-layer';
        this.annotationBubble = document.createElement('div');
        this.annotationBubble.className = 'chart-annotation-bubble';
        this.annotationBubble.setAttribute('role', 'tooltip');
        this.addButton = document.createElement('button');
        this.addButton.type = 'button';
        this.addButton.className = 'chart-annotation-add';
        this.addButton.setAttribute('aria-label', 'Add a note here');
        this.addButton.title = 'Add a note here';
        this.addButton.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>';
        this.annotationLayer.append(this.addButton, this.annotationBubble);
        wrapper.appendChild(this.annotationLayer);

        this.addButton.addEventListener('mouseenter', () => {
            clearTimeout(this.addButtonTimer);
            this.highlightSlot(Number(this.addButton.dataset.index));
        });
        this.addButton.addEventListener('mouseleave', () => {
            this.hideAddButton();
            this.highlightSlot(null);
        });
        this.addButton.addEventListener('click', (event) => {
            event.stopPropagation();
            const index = Number(this.addButton.dataset.index);
            const item = this.data[index];
            if (item) this.annotationOptions.onAdd?.(item, index, this.addButton);
        });
        this.annotationLayer.addEventListener('click', (event) => {
            const marker = event.target.closest('.chart-annotation-marker');
            if (!marker) return;
            event.stopPropagation();
            const index = Number(marker.dataset.index);
            this.hideAnnotationBubble();
            this.annotationOptions.onOpen?.(this.annotationGroups().get(index) || [], this.data[index], index, marker);
        });
        this.annotationLayer.addEventListener('mouseover', (event) => {
            const marker = event.target.closest('.chart-annotation-marker');
            if (!marker) return;
            this.showAnnotationBubble(marker);
            this.highlightSlot(Number(marker.dataset.index));
        });
        this.annotationLayer.addEventListener('mouseout', (event) => {
            const marker = event.target.closest('.chart-annotation-marker');
            if (!marker || marker.contains(event.relatedTarget)) return;
            this.hideAnnotationBubble();
            this.highlightSlot(null);
        });
        this.annotationLayer.addEventListener('focusin', (event) => {
            const marker = event.target.closest('.chart-annotation-marker');
            if (marker) this.showAnnotationBubble(marker);
        });
        this.annotationLayer.addEventListener('focusout', () => this.hideAnnotationBubble());
    }

    /** Pixel position of a slot: its X, the top of the plot and the point of its highest value. */
    slotPosition(index) {
        const x = this.chart.convertToPixel({ xAxisIndex: 0 }, index);
        const top = this.chart.convertToPixel({ yAxisIndex: 0 }, this.yMax || 0);
        const y = this.chart.convertToPixel({ yAxisIndex: 0 }, this.topValue(index));
        return Number.isFinite(x) && Number.isFinite(y) && Number.isFinite(top) ? { x, y, top } : null;
    }

    /**
     * Keeps the crosshair (or the bar shadow) on a slot while the pointer is on
     * its "+" or note marker, so it is clear which day it is for.
     * null puts it back where it was: hidden, or on the pinned slot.
     */
    highlightSlot(index) {
        if (!this.chart) return;
        this.highlightedIndex = index !== null && this.data[index] ? index : null;
        if (this.highlightedIndex !== null) {
            if (this.lockedIndex === null && this.tooltip) this.tooltip.classList.remove('visible');
            this.chart.dispatchAction({ type: 'showTip', seriesIndex: 0, dataIndex: index });
        } else if (this.lockedIndex !== null) {
            this.chart.dispatchAction({ type: 'showTip', seriesIndex: 0, dataIndex: this.lockedIndex });
        } else {
            this.chart.dispatchAction({ type: 'hideTip' });
        }
    }

    /** Where the note marker of a slot floats: above its highest point, inside the plot. */
    markerPosition(index) {
        const position = this.slotPosition(index);
        return position ? { x: position.x, y: Math.max(position.top, position.y - NOTE_LIFT) } : null;
    }

    /** Where the "+" of a slot shows: at the top of the plot, on the crosshair. */
    addPosition(index) {
        const position = this.slotPosition(index);
        return position ? { x: position.x, y: position.top - 12 } : null;
    }

    placeAnnotations() {
        if (!this.annotationLayer || !this.chart) return;
        this.annotationLayer.querySelectorAll('.chart-annotation-marker').forEach(marker => marker.remove());
        this.hideAnnotationBubble();
        const groups = this.annotationGroups();
        this.annotationLayer.classList.toggle('has-notes', groups.size > 0);
        for (const [index, notes] of groups) {
            const position = this.markerPosition(index);
            if (!position) continue;
            const marker = document.createElement('button');
            marker.type = 'button';
            marker.className = 'chart-annotation-marker';
            marker.dataset.index = String(index);
            marker.style.left = `${position.x}px`;
            marker.style.top = `${position.y}px`;
            marker.setAttribute('aria-label', `${notes.length} note${notes.length === 1 ? '' : 's'} on ${this.data[index]?.full_label || this.data[index]?.label || ''}`);
            marker.innerHTML = this.annotationOptions.icon(notes[0])
                + (notes.length > 1 ? `<span class="chart-annotation-count">${notes.length}</span>` : '');
            this.annotationLayer.insertBefore(marker, this.addButton);
        }
    }

    showAnnotationBubble(marker) {
        const index = Number(marker.dataset.index);
        const notes = this.annotationGroups().get(index);
        if (!notes || !this.annotationOptions.bubble) return;
        this.hideAddButton();
        this.annotationBubble.innerHTML = this.annotationOptions.bubble(notes, this.data[index]);
        const width = this.container.clientWidth;
        const bubbleWidth = this.annotationBubble.offsetWidth;
        const x = parseFloat(marker.style.left);
        this.annotationBubble.style.left = `${Math.max(4, Math.min(x - bubbleWidth / 2, width - bubbleWidth - 4))}px`;
        this.annotationBubble.style.top = `${parseFloat(marker.style.top) - 20}px`;
        this.annotationBubble.classList.add('visible');
    }

    hideAnnotationBubble() {
        this.annotationBubble?.classList.remove('visible');
    }

    /** The "+" under the hovered slot, unless it already has notes (its marker opens them). */
    showAddButton(index) {
        if (!this.addButton || !this.annotationOptions.onAdd) return;
        const item = this.data[index];
        const position = item && !item.is_forecast && !this.annotationGroups().has(index) ? this.addPosition(index) : null;
        if (!position) {
            this.hideAddButton(true);
            return;
        }
        clearTimeout(this.addButtonTimer);
        this.addButton.dataset.index = String(index);
        this.addButton.style.left = `${position.x}px`;
        this.addButton.style.top = `${position.y}px`;
        this.addButton.classList.add('visible');
    }

    /** Hidden a moment later, so that the pointer can reach it from the plot. */
    hideAddButton(now = false) {
        if (!this.addButton) return;
        clearTimeout(this.addButtonTimer);
        if (now) {
            this.addButton.classList.remove('visible');
            return;
        }
        this.addButtonTimer = setTimeout(() => this.addButton.classList.remove('visible'), 250);
    }

}

window.PetitstatsChart = PetitstatsChart;
