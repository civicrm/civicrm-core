(function (dc) {
  CRM.chart_kit = CRM.chart_kit || {};

  CRM.chart_kit.typeBackends = CRM.chart_kit.typeBackends || {};

  CRM.chart_kit.typeBackends.series = {
    adminTemplate: '~/crmChartKitAdmin/typeBackends/chartKitSeriesAdmin.html',

    getInitialDisplaySettings: () => ({
      showLegend: 'right',
      seriesDisplayType: 'line',
    }),

    getAxes: () => ({
      'x': {
        label: ts('X-Axis'),
        scaleTypes: ['date', 'numeric', 'categorical', 'integer', 'band'],
        reduceTypes: [],
        isDimension: true,
      },
      'w': {
        label: ts('Grouping'),
        scaleTypes: ['categorical'],
        reduceTypes: [],
        isDimension: true,
      },
      'y': {
        label: ts('Value'),
        sourceDataTypes: ['Integer', 'Money', 'Boolean'],
      },
      'z': {
        label: ts('Additional labels'),
        dataLabelTypes: ['title', 'label'],
        multiColumn: true,
        prepopulate: false,
      }
    }),

    hasCoordinateGrid: () => true,

    showLegend: (displayCtrl) => (displayCtrl._settings.showLegend && displayCtrl._settings.showLegend !== 'none'),

    // the legend gets the series "name", which is the delisted value of the series column
    legendTextAccessor: (displayCtrl) => ((d) => displayCtrl.getFirstColumnForAxis('w').renderValue(d.name)),

    // fallback to a line chart if we dont have a grouping column yet
    getChartConstructor: (displayCtrl) => displayCtrl.getColumnsForAxis('w') ? dc.seriesChart : dc.lineChart,

    loadChartData: (displayCtrl) => {
      displayCtrl.chart.chart((displayCtrl._settings.seriesDisplayType === 'bar') ? dc.barChart : dc.lineChart);

      // The datapoint key is a composite array that buildDimension builds from
      // getDimensionColumns(), in that column order. Resolve the x and grouping (w)
      // positions by axis rather than assuming a fixed order: the dimension columns
      // are not guaranteed to come out as [w, x], and if x and w are transposed the
      // grouping value gets plotted on the x-axis (off the scale domain) and every
      // point collapses to x = 0, so no lines are drawn.
      const dimCols = displayCtrl.getDimensionColumns();
      const xIndex = dimCols.findIndex((col) => col.axis === 'x');
      const wIndex = dimCols.findIndex((col) => col.axis === 'w');

      displayCtrl.chart
        .dimension(displayCtrl.dimension)
        .group(displayCtrl.group)
        .valueAccessor((d) => displayCtrl.getFirstColumnForAxis('y').valueAccessor(d))
        .keyAccessor((d) => d.key[xIndex])
        .seriesAccessor((d) => d.key[wIndex])
        // The parent seriesChart draws nothing itself - it composes a child chart per series, and
        // only those children render marks and labels. The parent's title accessor already reaches
        // them (compose() shares it), but its label accessor does not, so the data labels formatChart
        // turns on for every other chart type never appear. Push the label accessor onto each child;
        // childOptions is reapplied whenever the children are rebuilt.
        .childOptions({
          label: (d) => displayCtrl.renderDataLabel(d, 'label'),
        });

      displayCtrl.buildCoordinateGrid();

      // dc.seriesChart draws every series' bars at the same x, so with a bar display they
      // overlap and the taller series hides the shorter one. When showing bars, offset each
      // series within its category band so they sit side by side (a true grouped bar). Widths
      // and x are read from the band scale on each render (dc resets them from the scale before
      // this renderlet fires), so repeated renders do not accumulate the offset.
      if (displayCtrl._settings.seriesDisplayType === 'bar') {
        displayCtrl.chart.on('renderlet.groupSeriesBars', () => {
          const chart = displayCtrl.chart;
          const seriesCount = chart.selectAll('g.sub').nodes().length;
          if (seriesCount < 2) {
            return;
          }
          const bandWidth = (chart.x && chart.x().bandwidth) ? chart.x().bandwidth() : NaN;
          if (!Number.isFinite(bandWidth) || bandWidth <= 0) {
            return;
          }
          // Divide the band into seriesCount + 1 equal slots: each series takes one slot and the
          // spare slot splits into equal padding on both sides, so neighbouring category groups
          // stay visually separated. A bar fills 4/5 of its slot; the rest is the gap between bars.
          const seriesWidth = bandWidth / (seriesCount + 1);
          const barWidth = Math.max(1, Math.floor(seriesWidth * 4 / 5));
          const gap = Math.floor(seriesWidth - barWidth);
          for (let seriesIndex = 0; seriesIndex < seriesCount; seriesIndex++) {
            const offset = ((seriesWidth + gap) / 2) + (seriesIndex * seriesWidth);
            // Use chart.selectAll (dc's bundled d3 — there is no global d3 here) and offset via
            // transform, which is absolute, so repeated renders do not accumulate the shift.
            const seriesBars = chart.selectAll(`.sub._${seriesIndex} rect.bar`);
            seriesBars
              .attr('width', barWidth)
              .attr('transform', `translate(${offset}, 0)`);

            // dc draws its native bar labels centred on the full band and knows nothing about the
            // side-by-side offset above, so without this every series' label stacks at the same x
            // and overlapping pairs collide. Move each label to the centre of its own narrowed,
            // offset bar. The bar keeps its band x attribute (only width and transform change), so
            // the new centre is x + offset + barWidth / 2. Labels and bars share the child's data
            // order, so they line up by index. Set absolutely each render, so repeats don't drift.
            const barNodes = seriesBars.nodes();
            chart.selectAll(`.sub._${seriesIndex} text.barLabel`).nodes().forEach((label, labelIndex) => {
              const bar = barNodes[labelIndex];
              if (!bar) {
                return;
              }
              label.setAttribute('x', parseFloat(bar.getAttribute('x')) + offset + (barWidth / 2));
            });
          }
        });
      }
    }
  };
})(CRM.chart_kit.dc);

