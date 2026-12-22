@extends('layout.mainlayout')
@section('content')

<style>
    .dashboard-announcement-item.btn.btn-white:hover,
    .dashboard-announcement-item.btn.btn-white:focus,
    .dashboard-announcement-item.btn.btn-white:active {
        background-color: #f3f4f6;
        border-color: #d1d5db;
        color: #111827;
    }

    .dashboard-announcement-carousel-control.btn.btn-white:hover,
    .dashboard-announcement-carousel-control.btn.btn-white:focus,
    .dashboard-announcement-carousel-control.btn.btn-white:active {
        background-color: #f3f4f6;
        border-color: #d1d5db;
        color: #111827;
    }

    .dashboard-structure-scroll {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        padding: 20px 0;
        position: relative;
        z-index: 1;
        overflow-x: clip;
        overflow-y: clip;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        perspective: 2400px;
        perspective-origin: center center;
    }

    .widget-info-left {
        min-width: 0;
        position: relative;
        z-index: 1;
    }

    .widget-info-left > .dashboard-structure-panel {
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .dashboard-structure-panel {
        position: relative;
    }

    .dashboard-widget-toolbar {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        margin-bottom: 10px;
    }

    .dashboard-widget-drag-handle {
        cursor: grab;
    }

    .dashboard-widget-drag-handle:active {
        cursor: grabbing;
    }

    .dashboard-widget-locked .dashboard-widget-drag-handle {
        cursor: not-allowed;
        opacity: .55;
    }

    .dashboard-widget-sort-ghost {
        opacity: .45;
    }

    .dashboard-machine-status-list {
        max-height: 360px;
        overflow-y: auto;
    }

    #dashboard-widget-grid,
    #dashboard-widget-grid-secondary,
    #dashboard-widget-grid-tertiary,
    #dashboard-widget-grid-quaternary,
    #dashboard-employee-overtime {
        display: grid;
        grid-template-columns: repeat(12, minmax(0, 1fr));
        align-items: start;
        gap: 18px;
        margin: 0;
    }

    #dashboard-widget-grid-secondary {
        align-items: stretch;
    }

    #dashboard-widget-grid > *,
    #dashboard-widget-grid-secondary > *,
    #dashboard-widget-grid-tertiary > *,
    #dashboard-widget-grid-quaternary > *,
    #dashboard-employee-overtime > * {
        width: auto;
        max-width: 100%;
        min-width: 0;
        padding-right: 0;
        padding-left: 0;
    }

    .row > [data-dashboard-resizable-card] {
        min-width: 0;
    }

    #dashboard-widget-grid-tertiary > [data-dashboard-resizable-card="leave-summary"] {
        align-self: stretch;
    }

    .dashboard-leave-summary-body {
        display: flex;
        flex-direction: column;
    }

    .attendance-hours-layout {
        display: grid;
        grid-template-columns: minmax(250px, .8fr) minmax(0, 2fr);
        grid-template-rows: auto auto;
        gap: 18px;
    }

    .attendance-hours-attendance {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-width: 0;
        grid-row: 1 / span 2;
        padding: 18px;
        border: 1px solid #ff5b1d;
        border-radius: 4px;
        background: linear-gradient(145deg, #fffaf7, #fff);
        text-align: center;
    }

    .attendance-hours-ring {
        display: grid;
        width: 124px;
        height: 124px;
        margin: 14px 0 12px;
        place-items: center;
        border-radius: 50%;
        background: conic-gradient(#03c95a var(--attendance-progress), #edf1f5 0);
    }

    .attendance-hours-ring-content {
        display: flex;
        width: 116px;
        height: 116px;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: #fff;
    }

    .attendance-hours-metrics {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 18px;
        min-width: 0;
    }

    .attendance-hours-metric {
        min-width: 0;
        min-height: 166px;
        padding: 16px 18px;
        border: 1px solid #e7eaf0;
        border-radius: 6px;
        background: #fff;
        box-shadow: 0 1px 1px rgba(16, 24, 40, .04);
    }

    .attendance-hours-metric-value {
        margin: 6px 0 8px;
        font-size: 22px;
        font-weight: 600;
        white-space: nowrap;
    }

    .attendance-hours-metric-note {
        border-top: 1px solid #edf0f3;
        padding-top: 10px;
    }

    .attendance-hours-breakdown {
        min-width: 0;
        padding: 16px 18px;
        border: 1px solid #e7eaf0;
        border-radius: 6px;
        background: #fff;
        box-shadow: 0 1px 1px rgba(16, 24, 40, .04);
    }

    .attendance-hours-breakdown-metrics {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 16px;
    }

    .attendance-hours-breakdown-metric {
        min-width: 0;
    }

    .attendance-hours-timeline-scroll {
        max-width: 100%;
        overflow-x: auto;
    }

    .attendance-hours-timeline-bar,
    .attendance-hours-timeline-labels {
        min-width: 600px;
    }

    .attendance-hours-timeline-bar {
        position: relative;
        height: 30px;
        overflow: hidden;
        border-radius: 6px;
        background: #f3f5f7;
    }

    .attendance-hours-timeline-segment {
        position: absolute;
        top: 0;
        bottom: 0;
        min-width: 1px;
        border-radius: 5px;
        box-shadow: inset -4px 0 #fff;
    }

    .attendance-hours-timeline-segment.is-productive {
        background: #03c95a;
    }

    .attendance-hours-timeline-segment.is-break {
        background: #ffc107;
    }

    .attendance-hours-timeline-segment.is-overtime {
        background: #1b84ff;
    }

    .attendance-hours-timeline-labels {
        display: flex;
        justify-content: space-between;
        margin-top: 12px;
        color: #6b7280;
        font-size: 10px;
    }

    @media (max-width: 991.98px) {
        .attendance-hours-layout {
            grid-template-columns: 1fr;
        }

        .attendance-hours-attendance {
            grid-row: auto;
        }

        .attendance-hours-metrics {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 575.98px) {
        .attendance-hours-breakdown-metrics {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    .dashboard-widget-width-select-container {
        display: flex;
        align-items: center;
        gap: 8px;
        width: 82px;
        min-width: 82px;
        flex: 0 0 82px;
    }

    .dashboard-widget-width-select-container .ts-wrapper {
        width: 100%;
        min-width: 0;
        flex: 1 1 auto;
    }

    .dashboard-widget-width-select-container.is-custom-width {
        display: grid;
        grid-template-columns: minmax(0, 96px) minmax(0, 80px);
        gap: 8px;
        width: 184px;
        min-width: 184px;
        flex-basis: 184px;
    }

    .dashboard-widget-width-select-container.is-custom-width .ts-wrapper {
        width: 96px !important;
        min-width: 0 !important;
        max-width: 96px;
    }

    .dashboard-widget-custom-width-input {
        display: none;
        box-sizing: border-box;
        height: 38px;
        min-height: 38px;
        width: 80px;
        min-width: 0;
        max-width: 80px;
        padding: 4px 8px;
        font-size: 12px;
        line-height: 1.5;
        text-align: center;
    }

    .dashboard-widget-width-select-container.is-custom-width .dashboard-widget-custom-width-input {
        display: block;
    }

    .dashboard-widget-width-select-container .ts-wrapper,
    .dashboard-widget-width-select-container .ts-control,
    .dashboard-widget-width-select-container .dashboard-widget-custom-width-input {
        box-sizing: border-box;
        height: 38px !important;
        min-height: 38px !important;
        align-self: stretch;
    }

    .dashboard-widget-width-select-container .ts-control {
        box-sizing: border-box;
        height: 38px;
        min-height: 38px;
        display: flex;
        align-items: center;
        padding-top: 4px;
        padding-bottom: 4px;
        font-size: 12px;
    }

    [data-dashboard-static-widget="employee-overtime"] .dashboard-widget-width-select-container .ts-control::after {
        position: absolute;
        top: 50%;
        right: 12px;
        width: 6px;
        height: 6px;
        border-right: 1.5px solid #6c757d;
        border-bottom: 1.5px solid #6c757d;
        content: "";
        pointer-events: none;
        transform: translateY(-70%) rotate(45deg);
    }

    .employee-status-period-select-container {
        width: 125px;
        min-width: 125px;
        flex: 0 0 125px;
    }

    .employee-status-group-select-container {
        width: 150px;
        min-width: 125px;
        flex: 0 1 150px;
    }

    .employee-status-group-select-container .ts-wrapper,
    .employee-status-group-select-container .ts-control {
        width: 100% !important;
        min-width: 0;
        height: 38px !important;
        min-height: 38px !important;
        box-sizing: border-box;
    }

    .employee-status-group-select-container .ts-control {
        display: flex;
        align-items: center;
        padding: 6px 10px;
        font-size: 13px;
    }

    .employee-status-period-select-container .ts-wrapper,
    .employee-status-period-select-container .ts-control {
        width: 125px !important;
        min-width: 125px;
        height: 38px !important;
        min-height: 38px !important;
        box-sizing: border-box;
    }

    .employee-status-period-select-container .ts-control {
        display: flex;
        align-items: center;
        padding: 6px 10px;
        font-size: 13px;
    }

    .employee-status-detail-button {
        border: 0;
        background: transparent;
        color: inherit;
        cursor: pointer;
        font: inherit;
    }

    .employee-status-detail-button:hover {
        background-color: rgba(0, 0, 0, .03);
    }

    .employee-status-detail-button:focus-visible {
        outline: 2px solid var(--bs-primary);
        outline-offset: -2px;
    }

    .employee-status-modal-close {
        display: flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 32px;
        width: 32px;
        height: 32px;
        margin-left: auto;
        padding: 0;
    }

    .dashboard-structure-panel > .card-body {
        min-width: 0;
    }

    .dashboard-structure-overview {
        min-width: 0;
    }

    .dashboard-structure-panel .dashboard-structure-layout {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
        gap: 16px;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        margin-left: 0;
        margin-right: 0;
    }

    .dashboard-structure-panel .dashboard-structure-layout > * {
        width: auto;
        max-width: 100%;
        padding-right: 0;
        padding-left: 0;
    }

    .dashboard-structure-column {
        grid-column: 1 / -1;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        margin-top: 16px;
        overflow: clip;
    }

    .widget-info-right {
        position: relative;
        z-index: 2;
        min-width: 0;
        padding-right: 0;
    }

    .widget-info-right > .card {
        position: relative;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        border: 1px solid #e7eaf1;
        border-radius: 10px;
        background: #fff;
        overflow: hidden;
        isolation: isolate;
    }

    .dashboard-widget-positioned-header {
        position: relative;
        padding-right: 0;
        justify-content: flex-start !important;
    }

    .dashboard-widget-positioned-header > h5 {
        flex: 0 0 100%;
        max-width: calc(100% - 78px);
    }

    .dashboard-widget-position-controls {
        position: absolute;
        top: 8px;
        right: 12px;
        z-index: 3;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .dashboard-widget-position-controls > .btn {
        box-sizing: border-box;
        width: 34px;
        min-width: 34px;
        height: 34px;
        min-height: 34px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .dashboard-widget-positioned-header .dashboard-widget-toolbar {
        justify-content: flex-start;
    }

    .dashboard-widget-positioned-header .dashboard-widget-header-controls {
        flex: 0 1 auto;
        justify-content: flex-start;
        margin-bottom: 0 !important;
    }

    .dashboard-static-widget-header {
        display: grid !important;
        grid-template-columns: minmax(0, 1fr);
        align-items: start !important;
    }

    .dashboard-static-widget-header > .dashboard-widget-title-group,
    .dashboard-static-widget-header > .dashboard-widget-header-controls {
        grid-column: 1;
        width: 100%;
        min-width: 0;
    }

    .dashboard-static-widget-header > .dashboard-widget-title-group {
        box-sizing: border-box;
        padding-right: 78px;
    }

    .dashboard-static-widget-header > .dashboard-widget-header-controls {
        justify-content: flex-start;
    }

    .dashboard-widget-header-controls {
        display: flex;
        flex: 1 1 300px;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        min-width: 0;
        max-width: 100%;
    }

    .dashboard-widget-header-controls > * {
        min-width: 0;
        max-width: 100%;
    }

    .dashboard-widget-title-group {
        display: flex;
        flex: 1 1 420px;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        min-width: 0;
        max-width: 100%;
    }

    .widget-info-right .dashboard-widget-header-controls {
        flex: 0 1 auto;
    }

    .widget-info-right .dashboard-widget-positioned-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .widget-info-right .dashboard-widget-header-controls {
        width: auto;
        flex: 0 1 auto;
    }

    .widget-info-right .dashboard-widget-title-group {
        width: auto;
        flex: 0 1 auto;
    }

    .widget-info-right .dashboard-widget-title-group,
    .widget-info-right .dashboard-widget-filter-selects,
    .widget-info-right .dashboard-widget-header-controls {
        display: contents;
    }

    .widget-info-right .dashboard-widget-title-group h5 {
        flex: 0 0 100%;
        max-width: calc(100% - 78px);
    }

    .widget-info-right .dashboard-widget-header-controls > .dashboard-widget-width-select-container {
        width: 82px;
        min-width: 82px;
        flex: 0 0 82px;
    }

    .dashboard-widget-title-group h5 {
        margin-bottom: 0 !important;
    }

    .dashboard-widget-filter-selects {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
        min-width: 0;
        max-width: 100%;
    }

    .dashboard-widget-filter-select {
        min-width: 0;
    }

    .dashboard-widget-filter-select-grouping {
        width: 190px;
        flex: 0 1 190px;
    }

    .dashboard-widget-filter-select-metric {
        width: 145px;
        flex: 0 1 145px;
    }

    .dashboard-widget-filter-select .ts-wrapper {
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100%;
    }

    .dashboard-widget-filter-select .ts-wrapper,
    .dashboard-widget-filter-select .ts-control {
        box-sizing: border-box;
        height: 38px !important;
        min-height: 38px !important;
    }

    .dashboard-widget-filter-select .ts-control {
        display: flex;
        align-items: center;
        font-size: 12px;
    }

    .dashboard-structure-scroll.is-animated {
        overflow-x: clip;
        overflow-y: clip;
    }

    .dashboard-structure-track {
        display: flex;
        width: max-content;
        transform-style: preserve-3d;
    }

    .dashboard-structure-track.is-moving {
        will-change: transform;
    }

    .dashboard-structure-group {
        display: flex;
        align-items: stretch;
        flex: 0 0 auto;
        gap: 22px;
        padding-right: 22px;
        transform-style: preserve-3d;
    }

    .dashboard-structure-section-label {
        display: flex;
        align-items: center;
        flex: 0 0 150px;
        font-weight: 600;
    }

    .dashboard-structure-card {
        flex: 0 0 170px;
        width: 170px;
        position: relative;
        cursor: pointer;
        transform: translateY(var(--curve-y, 0px));
        transform-style: preserve-3d;
    }

    .dashboard-structure-card > .card {
        transform: rotateY(var(--curve-rotation, 0deg));
        transform-origin: center center;
        transition: none;
        backface-visibility: hidden;
    }

    .dashboard-structure-card:hover .link-default,
    .dashboard-structure-card:focus-within .link-default {
        color: #F26522;
    }

    .employee-chart-scroll {
        height: 350px;
        overflow-x: hidden;
        overflow-y: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
    }

    .employee-chart-row,
    .employee-chart-axis {
        display: grid;
        grid-template-columns: minmax(0, 40%) minmax(0, 60%);
    }

    .employee-grouping-chart {
        position: relative;
    }

    .employee-chart-row {
        align-items: center;
        height: 35px;
    }

    .employee-chart-label {
        overflow: hidden;
        padding-right: 10px;
        color: #111827;
        font-size: 10px;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .employee-chart-track {
        display: flex;
        height: 100%;
        align-items: center;
        border-left: 1px solid #e5e7eb;
    }

    .employee-chart-bar-stack {
        display: flex;
        overflow: hidden;
        border-radius: 6px;
        transition: width 500ms ease-out;
    }

    .employee-chart-bar {
        height: 100%;
        transition: width 500ms ease-out, height 300ms ease;
    }

    .employee-chart-bar-present {
        background-color: #16a34a;
    }

    .employee-chart-bar-count {
        background-color: #ff8146;
    }

    .employee-chart-tooltip {
        position: absolute;
        z-index: 10;
        width: max-content;
        min-width: 130px;
        max-width: 220px;
        box-sizing: border-box;
        border-radius: 4px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(0, 0, 0, .18);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 120ms ease;
    }

    .employee-chart-tooltip.is-visible {
        opacity: 1;
        visibility: visible;
    }

    .employee-chart-tooltip-title {
        overflow-wrap: anywhere;
        padding: 8px 10px;
        border-radius: 4px 4px 0 0;
        background: #f3f4f6;
        color: #64748b;
        font-size: 12px;
        white-space: normal;
    }

    .employee-chart-tooltip-value {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 9px 10px;
        color: #64748b;
        font-size: 12px;
        white-space: nowrap;
    }

    .employee-chart-tooltip-dot {
        width: 10px;
        height: 10px;
        flex: 0 0 10px;
        border-radius: 50%;
        background: #ff8146;
    }

    .employee-chart-tooltip-dot-present,
    .employee-chart-summary-dot-present {
        background: #16a34a;
    }

    .employee-chart-summary {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px 16px;
    }

    .employee-chart-summary-dot {
        width: 9px;
        height: 9px;
        border-radius: 50%;
    }

    .employee-chart-summary-dot-count {
        background: #ff8146;
    }

    .employee-chart-content {
        opacity: 1;
        transform: translateY(0);
        transition: opacity 180ms ease, transform 180ms ease;
    }

    .employee-chart-content.is-changing {
        opacity: 0;
        transform: translateY(4px);
    }

    .dashboard-chart-scroll {
        max-width: 100%;
        overflow-x: auto;
        scrollbar-width: thin;
        scrollbar-color: rgba(242, 101, 34, 0.5) #F4F6FA;
    }

    .dashboard-chart-scroll::-webkit-scrollbar {
        width: 5px;
        height: 5px;
        border-radius: 50px;
    }

    .dashboard-chart-scroll::-webkit-scrollbar-track {
        background: #F4F6FA;
        border-radius: 50px;
    }

    .dashboard-chart-scroll::-webkit-scrollbar-thumb {
        background: rgba(242, 101, 34, 0.5);
        border-radius: 50px;
    }

    .dashboard-chart-scroll::-webkit-scrollbar-thumb:hover {
        background: rgba(242, 101, 34, 0.75);
    }

    .employee-overtime-chart-viewport {
        min-width: 0;
    }

    .leave-conflict-date-range {
        width: 260px;
    }

    .leave-conflict-timeline {
        display: grid;
        align-items: stretch;
        border-top: 1px solid var(--bs-border-color);
        border-left: 1px solid var(--bs-border-color);
    }

    .leave-conflict-heading,
    .leave-conflict-day,
    .leave-conflict-person,
    .leave-conflict-track {
        min-height: 42px;
        border-right: 1px solid var(--bs-border-color);
        border-bottom: 1px solid var(--bs-border-color);
    }

    .leave-conflict-heading,
    .leave-conflict-day {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 6px 2px;
        color: var(--bs-secondary-color);
        font-size: 11px;
        font-weight: 600;
    }

    .leave-conflict-heading {
        justify-content: flex-start;
        padding-left: 10px;
    }

    .leave-conflict-day.is-conflict {
        background: rgba(220, 53, 69, .1);
        color: #b02a37;
    }

    .leave-conflict-person {
        display: flex;
        flex-direction: column;
        justify-content: center;
        gap: 2px;
        overflow: hidden;
        padding: 5px 10px;
    }

    .leave-conflict-person strong,
    .leave-conflict-person small {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .leave-conflict-person small {
        color: var(--bs-secondary-color);
        font-size: 11px;
    }

    .leave-conflict-track {
        display: grid;
        align-items: center;
        gap: 1px;
        padding: 0 1px;
    }

    .leave-conflict-bar {
        display: block;
        height: 20px;
        border-radius: 4px;
        background: #1b84ff;
    }

    .leave-conflict-bar.is-conflict {
        background: #dc3545;
    }

    .leave-conflict-legend {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px 18px;
        margin-bottom: 12px;
        color: var(--bs-secondary-color);
        font-size: 12px;
    }

    .leave-conflict-legend-item {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .leave-conflict-legend-swatch {
        width: 10px;
        height: 10px;
        border-radius: 3px;
        background: #1b84ff;
    }

    .leave-conflict-legend-swatch.is-conflict {
        background: #dc3545;
    }

    @media (max-width: 767.98px) {
        #dashboard-widget-grid,
        #dashboard-widget-grid-secondary,
        #dashboard-widget-grid-tertiary,
        #dashboard-widget-grid-quaternary,
        #dashboard-employee-overtime {
            grid-template-columns: minmax(0, 1fr);
        }

        #dashboard-widget-grid > *,
        #dashboard-widget-grid-secondary > *,
        #dashboard-widget-grid-tertiary > *,
        #dashboard-widget-grid-quaternary > *,
        #dashboard-employee-overtime > * {
            grid-column: 1 / -1 !important;
            width: 100% !important;
            max-width: 100% !important;
        }

        [data-dashboard-resizable-card] {
            flex: 0 0 100% !important;
            width: 100% !important;
            max-width: 100% !important;
        }

        .dashboard-widget-width-select-container {
            display: none !important;
        }

        .card-header.dashboard-widget-positioned-header {
            flex-wrap: wrap;
        }

        .dashboard-widget-position-controls {
            position: static;
            width: 100%;
            justify-content: flex-end;
            margin-bottom: 8px;
        }

        .card-header.dashboard-widget-positioned-header .dashboard-widget-position-controls {
            position: absolute;
            top: 8px;
            right: 12px;
            width: auto;
            margin-bottom: 0;
        }

        .dashboard-widget-positioned-header > h5 {
            flex-basis: 100%;
            max-width: calc(100% - 78px);
        }

        .dashboard-widget-header-controls {
            flex-basis: 100%;
            justify-content: flex-start;
        }

        .dashboard-widget-toolbar {
            justify-content: flex-start;
            flex-wrap: wrap;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .employee-chart-bar-stack,
        .employee-chart-bar,
        .employee-chart-tooltip,
        .employee-chart-content {
            transition: none;
        }
    }

    .employee-chart-ticks {
        display: flex;
        justify-content: space-between;
        border-top: 1px solid #e5e7eb;
        padding-top: 4px;
        color: #111827;
        font-size: 12px;
    }

    .clock-in-out-employee-list {
        max-height: 280px;
        overflow-y: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
    }

    .clock-in-out-status-viewport {
        overflow: hidden;
    }

    .clock-in-out-status-track {
        display: flex;
        width: 100%;
        transition: transform 260ms ease;
    }

    .clock-in-out-status-slide {
        flex: 0 0 100%;
        min-width: 0;
    }

    @media (prefers-reduced-motion: reduce) {
        .clock-in-out-status-track {
            transition: none;
        }
    }

</style>

<!-- ========================
        Start Page Content
    ========================= -->

<div class="page-wrapper">

    <!-- Start Content -->
    <div class="content">

        <!-- Breadcrumb -->
        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Admin Dashboard</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item">
                            <a href="{{url('index')}}"><i class="ti ti-smart-home"></i></a>
                        </li>
                        <li class="breadcrumb-item">
                            Dashboard
                        </li>
                        <li class="breadcrumb-item active" aria-current="page">Admin Dashboard</li>
                    </ol>
                </nav>
            </div>
            <div class="d-flex my-xl-auto right-content align-items-center flex-wrap ">
                <div class="me-2 mb-2">
                    <div class="dropdown">
                        <a href="javascript:void(0);"
                            class="dropdown-toggle btn btn-white d-inline-flex align-items-center"
                            data-bs-toggle="dropdown">
                            <i class="ti ti-file-export me-1"></i>Export
                        </a>
                        <ul class="dropdown-menu  dropdown-menu-end p-3">
                            <li>
                                <a href="javascript:void(0);" class="dropdown-item rounded-1"><i
                                        class="ti ti-file-type-pdf me-1"></i>Export as PDF</a>
                            </li>
                            <li>
                                <a href="javascript:void(0);" class="dropdown-item rounded-1"><i
                                        class="ti ti-file-type-xls me-1"></i>Export as Excel </a>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="mb-2">
                    <div class="input-icon w-100 position-relative">
                        <span class="input-icon-addon">
                            <i class="ti ti-calendar text-gray-9"></i>
                        </span>
                        <input type="text" class="form-control yearpicker" value="2025">
                    </div>
                </div>
                <div class="ms-2 mb-2 head-icons">
                    <a href="javascript:void(0);" class="" data-bs-toggle="tooltip" data-bs-placement="top"
                        data-bs-original-title="Collapse" id="collapse-header">
                        <i class="ti ti-chevrons-up"></i>
                    </a>
                </div>
            </div>
        </div>
        <!-- /Breadcrumb -->

        <!-- Welcome Wrap -->
        <div class="card border-0">
            <div class="card-body d-flex align-items-center justify-content-between flex-wrap pb-1">
                <div class="d-flex align-items-center mb-3">
                    <span class="avatar avatar-xl avatar-rounded flex-shrink-0{{ $currentUserProfilePic ? '' : ' bg-primary' }}">
                        @if ($currentUserProfilePic)
                            <img src="{{ \Illuminate\Support\Str::startsWith($currentUserProfilePic, ['http://', 'https://']) ? $currentUserProfilePic : tenant_asset($currentUserProfilePic) }}"
                                class="rounded-circle" alt="{{ $currentUserName }}">
                        @else
                            {{ strtoupper(substr($currentUserName, 0, 1)) }}
                        @endif
                    </span>
                    <div class="ms-3">
                        <h3 class="mb-2">Welcome Back, {{ $currentUserName }}</h3>
                        @if ($canApprovePendingRequests)
                            <p>You have <a href="{{ url('requests/pending') }}"
                                    class="text-primary text-decoration-underline">{{ $pendingApprovalCount }}</a>
                                Pending Approval Requests</p>
                        @endif
                    </div>
                </div>
                <div class="d-flex align-items-center flex-wrap mb-1">
                    <a href="#" class="btn btn-white me-2 mb-2" data-bs-toggle="modal" data-bs-target="#add_project"><i
                            class="ti ti-calendar-cog me-1"></i>Add Schedule</a>
                    @if (count($applicationModules) > 0)
                            <button type="button" class="btn btn-primary mb-2" data-bs-toggle="modal"
                                data-bs-target="#add_request_modal">
                                <i class="ti ti-square-rounded-plus me-1"></i>Add Requests
                            </button>
                    @endif
                </div>
            </div>
        </div>
        <!-- /Welcome Wrap -->

        @if (count($applicationModules) > 0)
            <div class="modal fade" id="add_request_modal" tabindex="-1" aria-labelledby="addRequestModalLabel"
                aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                    <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="addRequestModalLabel">Select an Application</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3">
                                    @foreach ($applicationModules as $module)
                                        <div class="col-md-6 col-lg-4">
                                            <a href="{{ url($module['path']) }}"
                                                class="btn btn-outline-primary w-100 h-100 d-flex align-items-center justify-content-between text-start">
                                                <span>{{ $module['label'] }}</span>
                                                <i class="ti ti-arrow-right ms-2"></i>
                                            </a>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="row" id="dashboard-widget-grid" data-dashboard-layout-user="{{ $currentUserId }}">

            @if (count($requestDashboardSummary['categories']) > 0)
                <div class="d-flex"
                    data-dashboard-widget="request-overview"
                    data-dashboard-widget-label="Request Overview"
                    data-dashboard-widget-locked="false"
                    data-dashboard-widget-width="12">
                    <div class="card flex-fill">
                        <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                            <div class="dashboard-widget-position-controls">
                                <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                    data-dashboard-drag-handle aria-label="Move Request Overview section"
                                    title="Drag to move">
                                    <i class="ti ti-grip-vertical"></i>
                                </button>
                                <button type="button" class="btn btn-white border btn-sm"
                                    data-dashboard-widget-lock aria-label="Lock Request Overview position"
                                    aria-pressed="false" title="Lock position">
                                    <i class="ti ti-lock-open"></i>
                                </button>
                            </div>
                            <h5 class="mb-2">Request Overview</h5>
                            <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                                <div class="dashboard-widget-width-select-container">
                                    <select class="form-control select2 dashboard-widget-width-select"
                                        data-dashboard-width-select aria-label="Request Overview card width">
                                        <option value="12" selected>1/1</option>
                                        <option value="6">1/2</option>
                                        <option value="4">1/3</option>
                                        <option value="auto">Auto</option>
                                        <option value="custom">Custom</option>
                                    </select>
                                    <input type="number" class="form-control dashboard-widget-custom-width-input"
                                        data-dashboard-custom-width-input min="1" max="12" step="1" value="12" required hidden
                                        aria-label="Custom Request Overview width in columns"
                                        title="Enter 1 to 12 columns">
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between flex-wrap mb-3">
                                <p class="text-muted mb-0">Request totals and the latest activity available to you.</p>
                            </div>
                            <div class="row g-3">
                                @foreach ($requestDashboardSummary['categories'] as $category)
                                    <div class="col-6 col-md">
                                        <a href="{{ route($category['route'], ['tenant' => tenant('id')]) }}"
                                            class="d-block h-100 border rounded p-3 text-center text-hover-primary">
                                            <span class="text-muted d-block mb-2">{{ $category['label'] }}</span>
                                            <span class="fs-24 fw-bold text-{{ $category['color'] }}">{{ $category['count'] }}</span>
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                            <div class="mt-4">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <h6 class="mb-0">Latest Requests</h6>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-muted fs-13">{{ count($requestDashboardSummary['latest']) }} items</span>
                                        @if (count($requestDashboardSummary['latest']) > 1)
                                            <div class="d-flex gap-1">
                                                <button type="button" class="btn btn-white border btn-sm"
                                                    data-bs-target="#request-overview-latest" data-bs-slide="prev"
                                                    aria-label="Previous latest request">
                                                    <i class="ti ti-chevron-left"></i>
                                                </button>
                                                <button type="button" class="btn btn-white border btn-sm"
                                                    data-bs-target="#request-overview-latest" data-bs-slide="next"
                                                    aria-label="Next latest request">
                                                    <i class="ti ti-chevron-right"></i>
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                @if (count($requestDashboardSummary['latest']) > 0)
                                    <div id="request-overview-latest"
                                        class="carousel slide"
                                        aria-label="Latest requests"
                                        data-bs-ride="carousel"
                                        data-bs-interval="5000"
                                        data-bs-pause="hover">
                                        <div class="carousel-inner">
                                            @foreach ($requestDashboardSummary['latest'] as $requestItem)
                                                <div class="carousel-item @if ($loop->first) active @endif">
                                                    <div class="d-flex align-items-center justify-content-between gap-2 border-bottom py-2">
                                                        <div class="d-flex align-items-center overflow-hidden">
                                                            <span class="avatar avatar-md rounded-circle bg-light text-muted me-2 flex-shrink-0">
                                                                <i class="ti ti-user fs-16"></i>
                                                            </span>
                                                            <div class="overflow-hidden">
                                                                <h6 class="text-truncate mb-1 fs-14 fw-medium"
                                                                    title="{{ $requestItem['employees'] }}">{{ $requestItem['employees'] }}</h6>
                                                                <p class="fs-13 mb-0 text-muted text-truncate">
                                                                    {{ $requestItem['requestType'] }} <span class="mx-1">&middot;</span>{{ $requestItem['date'] }}
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <span class="badge badge-soft-{{ match ($requestItem['status']) {
                                                            'approved' => 'success',
                                                            'upcoming' => 'info',
                                                            'rejected' => 'danger',
                                                            'cancelled' => 'secondary',
                                                            default => 'warning',
                                                        } }} flex-shrink-0">{{ ucfirst($requestItem['status']) }}</span>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <div class="py-3">
                                        <p class="text-center text-muted py-4 mb-0">No requests found.</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Widget Info -->
            <div class="d-flex widget-info-left"
                data-dashboard-widget="overview"
                data-dashboard-widget-label="Overview"
                data-dashboard-widget-locked="false"
                data-dashboard-widget-width="6">
                <div class="card flex-fill dashboard-structure-panel">
                    <div class="card-body dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Overview section" title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Overview position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <div class="dashboard-widget-toolbar">
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Overview card width">
                                    <option value="12">1/1</option>
                                    <option value="6" selected>1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="6" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                        <div class="row dashboard-structure-layout">
                            <div class="col-md-4 col-sm-6 d-flex">
                                <div class="card flex-fill dashboard-structure-overview">
                                    <div class="card-body">
                                        <span class="avatar rounded-circle bg-primary mb-2">
                                            <i class="ti ti-calendar-share fs-16"></i>
                                        </span>
                                        <h6 class="fs-13 fw-medium text-default mb-1">Attendance Overview</h6>
                                        <h3 class="mb-3">{{ $attendanceCount }}/{{ $userCount }}</h3>
                                        <a href="{{ url('time-management/time-card') }}" class="link-default">View Details</a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-6 d-flex">
                                <div class="card flex-fill dashboard-structure-overview">
                                    <div class="card-body">
                                        <span class="avatar rounded-circle bg-primary mb-2">
                                            <i class="ti ti-calendar-event fs-16"></i>
                                        </span>
                                        <h6 class="fs-13 fw-medium text-default mb-2">My Dates</h6>
                                        <p class="fs-13 text-muted mb-1">Birthdate</p>
                                        <h6 class="mb-2">{{ $currentUserDob?->format('d M Y') ?? 'Not provided' }}</h6>
                                        <p class="fs-13 text-muted mb-1">Joining Date</p>
                                        <h6 class="mb-0">{{ $currentUserJoinDate?->format('d M Y') ?? 'Not provided' }}</h6>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-6 d-flex">
                                <div class="card flex-fill dashboard-structure-overview">
                                    <div class="card-body">
                                        <span class="avatar rounded-circle bg-primary mb-2">
                                            <i class="ti ti-cake fs-16"></i>
                                        </span>
                                        <h6 class="fs-13 fw-medium text-default mb-2">Birthdays</h6>
                                        <p class="fs-13 text-muted mb-1">Today</p>
                                        @forelse ($birthdaysToday as $birthday)
                                            <p class="fs-13 fw-medium mb-1 text-truncate" title="{{ $birthday['name'] }}">{{ $birthday['name'] }}</p>
                                        @empty
                                            <p class="fs-13 text-muted mb-2">No birthdays today</p>
                                        @endforelse
                                        <p class="fs-13 text-muted mb-1 mt-2">Tomorrow</p>
                                        @forelse ($birthdaysTomorrow as $birthday)
                                            <p class="fs-13 fw-medium mb-1 text-truncate" title="{{ $birthday['name'] }}">{{ $birthday['name'] }}</p>
                                        @empty
                                            <p class="fs-13 text-muted mb-0">No birthdays tomorrow</p>
                                        @endforelse
                                    </div>
                                </div>
                            </div>
                            @if (count($structureSections) > 0)
                                <div class="col-12 dashboard-structure-column">
                                    <div class="dashboard-structure-scroll" data-dashboard-marquee tabindex="0"
                                        role="region" aria-label="Company and employee structure counts">
                                        <div class="dashboard-structure-track" data-dashboard-marquee-track>
                                            <div class="dashboard-structure-group">
                                                @foreach ($structureSections as $section)
                                                    @foreach ($section['cards'] as $card)
                                                        <div class="dashboard-structure-card d-flex"
                                                            data-href="{{ url($card['path']) }}">
                                                            <div class="card flex-fill">
                                                                <div class="card-body">
                                                                    <span class="avatar rounded-circle bg-primary mb-2">
                                                                        <i class="ti {{ $card['icon'] }} fs-16"></i>
                                                                    </span>
                                                                    <h6 class="fs-13 fw-medium text-default mb-1">{{ $card['label'] }}</h6>
                                                                    <h3 class="mb-3">{{ $card['count'] }}</h3>
                                                                    <a href="{{ url($card['path']) }}" class="link-default">View All</a>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Widget Info -->

            <!-- Employees By Department -->
            <div class="d-flex widget-info-right"
                data-dashboard-widget="employee-grouping"
                data-dashboard-widget-label="Employees By master"
                data-dashboard-widget-locked="false"
                data-dashboard-widget-width="6">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Employees By master section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Employees By master position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <div class="dashboard-widget-title-group">
                            <h5 id="employee-grouping-title">Employees By Department</h5>
                            <div class="dashboard-widget-filter-selects">
                                <div class="dashboard-widget-filter-select dashboard-widget-filter-select-grouping">
                                    <select class="form-control select2" data-employee-grouping-select
                                        aria-label="Employee grouping">
                                        @foreach ($employeeGroupings as $key => $grouping)
                                            <option value="{{ $key }}" @selected($key === 'department')>
                                                By {{ $grouping['label'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="dashboard-widget-filter-select dashboard-widget-filter-select-metric">
                                    <select class="form-control select2" data-employee-metric-select
                                        aria-label="Employee count metric">
                                        <option value="count" selected>Count Based</option>
                                        <option value="present">Present Based</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Employees By master card width">
                                    <option value="12">1/1</option>
                                    <option value="6" selected>1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="6" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <script type="application/json" id="employee-grouping-data">@json($employeeGroupings)</script>
                        <div id="employee-chart-content" class="employee-chart-content">
                            <div id="emp-department" class="employee-grouping-chart">
                                <div id="employee-chart-scroll" class="employee-chart-scroll" tabindex="0"
                                    role="region" aria-label="Scrollable employee master counts">
                                    <div id="employee-chart-rows" role="list"></div>
                                </div>
                                <div class="employee-chart-axis">
                                    <div></div>
                                    <div id="employee-chart-ticks" class="employee-chart-ticks"></div>
                                </div>
                                <div id="employee-chart-tooltip" class="employee-chart-tooltip" role="tooltip"
                                    aria-hidden="true">
                                    <div id="employee-chart-tooltip-title" class="employee-chart-tooltip-title"></div>
                                    <div class="employee-chart-tooltip-value">
                                        <span id="employee-chart-tooltip-dot" class="employee-chart-tooltip-dot"></span>
                                        <span><span id="employee-chart-tooltip-label">Employee Count</span>:
                                            <strong id="employee-chart-tooltip-count"></strong></span>
                                    </div>
                                </div>
                            </div>
                            <p class="employee-chart-summary fs-13 mb-0 mt-2">
                                <i id="employee-chart-summary-dot" class="employee-chart-summary-dot employee-chart-summary-dot-count"></i>
                                <span id="employee-grouping-summary-text">Summary: {{ $employeeGroupings['department']['summaryCount'] }} employees linked to
                                    {{ count($employeeGroupings['department']['categories']) }} visible masters.</span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Employees By Department -->

            @if ($canViewMachineStatus)
                <div class="d-flex"
                    data-dashboard-widget="machine-status"
                    data-dashboard-widget-label="Machine Status"
                    data-dashboard-widget-locked="false"
                    data-dashboard-widget-width="6">
                    <div class="card flex-fill">
                        <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                            <div class="dashboard-widget-position-controls">
                                <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                    data-dashboard-drag-handle aria-label="Move Machine Status section"
                                    title="Drag to move">
                                    <i class="ti ti-grip-vertical"></i>
                                </button>
                                <button type="button" class="btn btn-white border btn-sm"
                                    data-dashboard-widget-lock aria-label="Lock Machine Status position"
                                    aria-pressed="false" title="Lock position">
                                    <i class="ti ti-lock-open"></i>
                                </button>
                            </div>
                            <div class="dashboard-widget-title-group">
                                <h5 class="mb-1">Machine Network Status</h5>
                                <p class="fs-13 text-muted mb-0">Current saved status by area</p>
                            </div>
                            <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                                <a href="{{ url('company-structure/machines') }}"
                                    class="btn btn-white border btn-sm">View Machines</a>
                                <div class="dashboard-widget-width-select-container">
                                    <select class="form-control select2 dashboard-widget-width-select"
                                        data-dashboard-width-select aria-label="Machine Status card width">
                                        <option value="12">1/1</option>
                                        <option value="6" selected>1/2</option>
                                        <option value="4">1/3</option>
                                        <option value="auto">Auto</option>
                                        <option value="custom">Custom</option>
                                    </select>
                                    <input type="number" class="form-control dashboard-widget-custom-width-input"
                                        data-dashboard-custom-width-input min="1" max="12" step="1" value="6"
                                        required hidden aria-label="Custom Machine Status width in columns"
                                        title="Enter 1 to 12 columns">
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            @if ($machineStatusByArea->isEmpty())
                                <p class="text-muted text-center py-4 mb-0">
                                    No machines are available for your data policy.
                                </p>
                            @else
                                <div class="dashboard-machine-status-list">
                                    @foreach ($machineStatusByArea as $areaStatus)
                                        <div class="border rounded p-3 mb-3">
                                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                                <h6 class="mb-0">{{ $areaStatus['area'] }}</h6>
                                                <span class="text-muted fs-13">{{ $areaStatus['total'] }} machines</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2 mb-2">
                                                <span class="badge badge-soft-success">{{ $areaStatus['online'] }} Online</span>
                                                <span class="badge badge-soft-danger">{{ $areaStatus['offline'] }} Offline</span>
                                            </div>
                                            @foreach ($areaStatus['machines'] as $machine)
                                                <div class="d-flex align-items-center justify-content-between gap-2 border-top py-2">
                                                    <span class="text-truncate" title="{{ $machine['name'] }}">
                                                        {{ $machine['name'] }}
                                                    </span>
                                                    <span class="badge badge-soft-{{ match ($machine['status_key']) {
                                                        'online' => 'success',
                                                        'offline' => 'danger',
                                                        default => 'secondary',
                                                    } }} flex-shrink-0">{{ $machine['status'] }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

        </div>

        <div class="row" id="dashboard-widget-grid-secondary"
            data-dashboard-layout-user="{{ $currentUserId }}">

            <!-- Attendance and Working Hours -->
            <div class="d-flex" data-dashboard-static-widget="attendance-hours"
                data-dashboard-widget-label="Attendance and Working Hours"
                data-dashboard-widget-width="12">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap gap-2 dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Attendance and Working Hours section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Attendance and Working Hours position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Attendance &amp; Working Hours</h5>
                    </div>
                    <div class="card-body">
                        <div class="attendance-hours-layout">
                            <section class="attendance-hours-attendance"
                                aria-label="Today's attendance hours for {{ $currentUserName }}">
                                <h6 class="fw-medium text-gray-5 mb-1">Attendance</h6>
                                <h4 class="mb-0" data-attendance-clock
                                    data-timestamp="{{ now()->timestamp }}"
                                    data-timezone="{{ config('app.timezone') }}">{{ now()->format('h:i:s A, d M Y') }}</h4>
                                <div class="attendance-hours-ring"
                                    style="--attendance-progress: {{ number_format($currentUserAttendanceProgress, 2, '.', '') }}%">
                                    <div class="attendance-hours-ring-content">
                                        <span class="fs-13 text-gray-5">Total Hours</span>
                                        <strong class="fs-20">{{ $currentUserAttendanceDaySummary['total_working'] }}</strong>
                                        <span class="fs-12 text-gray-5">worked today</span>
                                    </div>
                                </div>
                                <span class="badge badge-dark badge-md mb-3">
                                    {{ $currentUserName }}
                                </span>
                                <a href="{{ url('attendance-report') }}" class="btn btn-primary w-100">View Attendance</a>
                            </section>
                            <section class="attendance-hours-metrics" aria-label="Your working hours">
                                @foreach ([
                                    ['label' => 'Total Hours Today', 'value' => $attendanceHoursSummary['today'], 'icon' => 'ti-clock-stop', 'color' => 'bg-primary', 'note' => 'Your hours today'],
                                    ['label' => 'Total Hours Week', 'value' => $attendanceHoursSummary['week'], 'icon' => 'ti-clock-up', 'color' => 'bg-dark', 'note' => 'Your hours this week'],
                                    ['label' => 'Total Hours Month', 'value' => $attendanceHoursSummary['month'], 'icon' => 'ti-calendar-up', 'color' => 'bg-info', 'note' => 'Your hours this month'],
                                    ['label' => 'Overtime This Month', 'value' => $attendanceHoursSummary['overtime'], 'icon' => 'ti-calendar-star', 'color' => 'bg-pink', 'note' => 'Your recorded overtime'],
                                ] as $metric)
                                    <div class="attendance-hours-metric">
                                        <span class="avatar avatar-sm {{ $metric['color'] }} mb-2">
                                            <i class="ti {{ $metric['icon'] }}"></i>
                                        </span>
                                        <div class="attendance-hours-metric-value">{{ $metric['value'] }}</div>
                                        <p class="fw-medium text-truncate mb-2">{{ $metric['label'] }}</p>
                                        <div class="attendance-hours-metric-note">
                                            <p class="d-flex align-items-center fs-13 mb-0">
                                                <span class="avatar avatar-xs rounded-circle bg-success flex-shrink-0 me-2">
                                                    <i class="ti ti-check fs-12"></i>
                                                </span>
                                                <span class="text-truncate">{{ $metric['note'] }}</span>
                                            </p>
                                        </div>
                                    </div>
                                @endforeach
                            </section>
                            <section class="attendance-hours-breakdown" aria-label="Today's work-hours breakdown">
                                <div class="attendance-hours-breakdown-metrics">
                                    @foreach ([
                                        ['label' => 'Total Working hours', 'value' => $attendanceDaySummary['total_working'], 'color' => 'text-gray-5'],
                                        ['label' => 'Productive Hours', 'value' => $attendanceDaySummary['productive'], 'color' => 'text-success'],
                                        ['label' => 'Break hours', 'value' => $attendanceDaySummary['break'], 'color' => 'text-warning'],
                                        ['label' => 'Overtime', 'value' => $attendanceDaySummary['overtime'], 'color' => 'text-info'],
                                    ] as $metric)
                                        <div class="attendance-hours-breakdown-metric">
                                            <p class="d-flex align-items-center mb-1">
                                                <i class="ti ti-point-filled {{ $metric['color'] }} me-1"></i>
                                                {{ $metric['label'] }}
                                            </p>
                                            <h3 class="mb-0">{{ $metric['value'] }}</h3>
                                        </div>
                                    @endforeach
                                </div>
                                @if ($attendanceDaySummary['has_schedule'])
                                    <div class="attendance-hours-timeline-scroll">
                                        <div class="attendance-hours-timeline-bar" role="img"
                                            aria-label="Today's work timeline, {{ $attendanceDaySummary['ticks'][0] }} to {{ $attendanceDaySummary['ticks'][count($attendanceDaySummary['ticks']) - 1] }}">
                                            @foreach ($attendanceDaySummary['segments'] as $segment)
                                                <span
                                                    class="attendance-hours-timeline-segment is-{{ $segment['type'] }}"
                                                    style="left: {{ number_format($segment['left'], 4, '.', '') }}%; width: {{ number_format($segment['width'], 4, '.', '') }}%"
                                                    title="{{ ucfirst($segment['type']) }}: {{ $segment['start'] }}–{{ $segment['end'] }}"></span>
                                            @endforeach
                                        </div>
                                        <div class="attendance-hours-timeline-labels">
                                            @foreach ($attendanceDaySummary['ticks'] as $tick)
                                                <span>{{ $tick }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <p class="text-muted fs-13 mb-0">No attendance or shift times recorded today.</p>
                                @endif
                            </section>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Attendance and Working Hours -->

            <!-- Total Employee -->
            <div class="d-flex"
                data-dashboard-widget="employee-status"
                data-dashboard-widget-label="Employee Status"
                data-dashboard-widget-locked="false"
                data-dashboard-widget-width="6">
                <div class="card flex-fill" data-employee-status-card aria-busy="false">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Employee Status section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Employee Status position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Employee Status</h5>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="employee-status-group-select-container">
                                <select class="form-control select2" data-employee-status-grouping
                                    aria-label="Employee status grouping">
                                    @foreach ($employeeGroupings as $key => $grouping)
                                        <option value="{{ $key }}" @selected($key === 'department')>
                                            By {{ $grouping['label'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="employee-status-group-select-container">
                                <select class="form-control select2" data-employee-status-master
                                    aria-label="Employee status grouping value">
                                    <option value="">All Departments</option>
                                    @foreach ($employeeGroupings['department']['categories'] as $index => $category)
                                        <option value="{{ $employeeGroupings['department']['categoryIds'][$index] }}">
                                            {{ $category }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="employee-status-period-select-container">
                                <select class="form-control select2 employee-status-period-select"
                                    name="employee_status_period" aria-label="Employee Status period"
                                    data-employee-status-period
                                    data-employee-status-url="{{ url('dashboard/employee-status') }}"
                                    data-employee-status-details-url="{{ url('dashboard/employee-status/employees') }}"
                                    data-csrf-token="{{ csrf_token() }}">
                                    <option value="today" @selected($employeeStatusPeriod === 'today')>Today</option>
                                    <option value="yesterday" @selected($employeeStatusPeriod === 'yesterday')>Yesterday</option>
                                    <option value="this_week" @selected($employeeStatusPeriod === 'this_week')>This Week</option>
                                    <option value="last_week" @selected($employeeStatusPeriod === 'last_week')>Last Week</option>
                                    <option value="this_month" @selected($employeeStatusPeriod === 'this_month')>This Month</option>
                                    <option value="last_month" @selected($employeeStatusPeriod === 'last_month')>Last Month</option>
                                </select>
                            </div>
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Employee Status card width">
                                    <option value="12">1/1</option>
                                    <option value="6" selected>1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="6" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="small text-danger d-none mb-2" data-employee-status-feedback role="status"
                            aria-live="polite"></div>
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <p class="fs-13 mb-3">Total Employee</p>
                            <h3 class="mb-3" data-employee-status-total>{{ number_format($totalEmployees) }}</h3>
                        </div>
                        <div class="progress-stacked emp-stack mb-3">
                            <div class="progress" role="progressbar" aria-label="Present"
                                aria-valuenow="{{ (int) round($employeeStatusPercentages['present']) }}"
                                aria-valuemin="0" aria-valuemax="100"
                                data-employee-status-progress="present"
                                style="width: {{ number_format($employeeStatusPercentages['present'], 2, '.', '') }}%">
                                <div class="progress-bar bg-success"></div>
                            </div>
                            <div class="progress" role="progressbar" aria-label="Partial Absent"
                                aria-valuenow="{{ (int) round($employeeStatusPercentages['partial_absent']) }}"
                                aria-valuemin="0" aria-valuemax="100"
                                data-employee-status-progress="partial_absent"
                                style="width: {{ number_format($employeeStatusPercentages['partial_absent'], 2, '.', '') }}%">
                                <div class="progress-bar bg-warning"></div>
                            </div>
                            <div class="progress" role="progressbar" aria-label="Complete Absent"
                                aria-valuenow="{{ (int) round($employeeStatusPercentages['complete_absent']) }}"
                                aria-valuemin="0" aria-valuemax="100"
                                data-employee-status-progress="complete_absent"
                                style="width: {{ number_format($employeeStatusPercentages['complete_absent'], 2, '.', '') }}%">
                                <div class="progress-bar bg-danger"></div>
                            </div>
                            <div class="progress" role="progressbar" aria-label="Leave"
                                aria-valuenow="{{ (int) round($employeeStatusPercentages['leave']) }}"
                                aria-valuemin="0" aria-valuemax="100"
                                data-employee-status-progress="leave"
                                style="width: {{ number_format($employeeStatusPercentages['leave'], 2, '.', '') }}%">
                                <div class="progress-bar bg-info"></div>
                            </div>
                        </div>
                        <div class="border mb-3">
                            <div class="row gx-0">
                                <div class="col-6">
                                    <button type="button"
                                        class="employee-status-detail-button p-2 flex-fill border-end border-bottom text-start w-100"
                                        data-employee-status-detail="present"
                                        aria-label="View employees marked present">
                                        <span class="d-block fs-13 mb-2"><i class="ti ti-square-rounded-filled text-success fs-12 me-2"></i>Present
                                            <span class="text-gray-9" data-employee-status-percent="present">({{ (int) round($employeeStatusPercentages['present']) }}%)</span>
                                        </span>
                                        <span class="d-block fs-40 fw-bold mb-2" data-employee-status-count="present">{{ number_format($employeeStatusCounts['present']) }}</span>
                                    </button>
                                </div>
                                <div class="col-6">
                                    <button type="button"
                                        class="employee-status-detail-button p-2 flex-fill border-bottom text-end w-100"
                                        data-employee-status-detail="partial_absent"
                                        aria-label="View employees marked partially absent">
                                        <span class="d-block fs-13 mb-2"><i class="ti ti-square-rounded-filled me-2 text-warning fs-12"></i>Partial Absent
                                            <span class="text-gray-9" data-employee-status-percent="partial_absent">({{ (int) round($employeeStatusPercentages['partial_absent']) }}%)</span>
                                        </span>
                                        <span class="d-block fs-40 fw-bold mb-2" data-employee-status-count="partial_absent">{{ number_format($employeeStatusCounts['partial_absent']) }}</span>
                                    </button>
                                </div>
                                <div class="col-6">
                                    <button type="button"
                                        class="employee-status-detail-button p-2 flex-fill border-end text-start w-100"
                                        data-employee-status-detail="complete_absent"
                                        aria-label="View employees marked completely absent">
                                        <span class="d-block fs-13 mb-2"><i class="ti ti-square-rounded-filled me-2 text-danger fs-12"></i>Complete Absent
                                            <span class="text-gray-9" data-employee-status-percent="complete_absent">({{ (int) round($employeeStatusPercentages['complete_absent']) }}%)</span>
                                        </span>
                                        <span class="d-block fs-40 fw-bold mb-2" data-employee-status-count="complete_absent">{{ number_format($employeeStatusCounts['complete_absent']) }}</span>
                                    </button>
                                </div>
                                <div class="col-6">
                                    <button type="button"
                                        class="employee-status-detail-button p-2 flex-fill text-end w-100"
                                        data-employee-status-detail="leave"
                                        aria-label="View employees marked on leave">
                                        <span class="d-block fs-13 mb-2"><i class="ti ti-square-rounded-filled text-info me-2 fs-12"></i>Leave
                                            <span class="text-gray-9" data-employee-status-percent="leave">({{ (int) round($employeeStatusPercentages['leave']) }}%)</span>
                                        </span>
                                        <span class="d-block fs-40 fw-bold mb-2" data-employee-status-count="leave">{{ number_format($employeeStatusCounts['leave']) }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="mb-0">Top Performer</h6>
                            <div class="d-flex gap-1 @if ($topPerformers->count() <= 1) d-none @endif"
                                data-employee-status-carousel-controls>
                                <button type="button" class="btn btn-white border btn-sm"
                                    data-bs-target="#employee-status-performers" data-bs-slide="prev"
                                    aria-label="Previous top performer">
                                    <i class="ti ti-chevron-left"></i>
                                </button>
                                <button type="button" class="btn btn-white border btn-sm"
                                    data-bs-target="#employee-status-performers" data-bs-slide="next"
                                    aria-label="Next top performer">
                                    <i class="ti ti-chevron-right"></i>
                                </button>
                            </div>
                        </div>
                        <div id="employee-status-performers" class="carousel slide mb-3"
                            data-bs-ride="carousel" data-bs-interval="5000">
                            <div class="carousel-inner" data-employee-status-performer-list>
                                @foreach ($topPerformers as $performer)
                                    <div class="carousel-item @if ($loop->first) active @endif">
                                        <div class="p-2 d-flex align-items-center justify-content-between border border-primary bg-primary-100 br-5 perfomer-card">
                                            <div class="d-flex align-items-center overflow-hidden">
                                                <span class="me-2 flex-shrink-0">
                                                    <i class="ti ti-award-filled text-primary fs-24"></i>
                                                </span>
                                                <span class="avatar avatar-md me-2 flex-shrink-0">
                                                    @if ($performer['profile_pic_url'])
                                                        <img src="{{ $performer['profile_pic_url'] }}"
                                                            class="rounded-circle border border-white" alt="">
                                                    @else
                                                        <span class="avatar-title rounded-circle bg-light text-dark">
                                                            {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($performer['name'], 0, 1)) }}
                                                        </span>
                                                    @endif
                                                </span>
                                                <div class="overflow-hidden">
                                                    <h6 class="text-truncate mb-1 fs-14 fw-medium">{{ $performer['name'] }}</h6>
                                                    <p class="fs-13 mb-0 text-truncate">{{ $performer['designation'] }}</p>
                                                </div>
                                            </div>
                                            <div class="text-end ms-2 flex-shrink-0">
                                                <p class="fs-13 mb-1">Performance</p>
                                                <h5 class="text-primary mb-0">{{ $performer['performance'] }}%</h5>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <p class="text-muted mb-3 @if ($topPerformers->isNotEmpty()) d-none @endif"
                            data-employee-status-empty>No attendance data for this period.</p>
                        <a href="{{ url('time-management/time-card') }}" class="btn btn-light btn-md w-100">View All Employees</a>
                    </div>
                </div>
            </div>
            <!-- /Total Employee -->

            <!-- Attendance Overview -->
            <div class="d-flex" data-dashboard-static-widget="attendance-overview"
                data-dashboard-widget-label="Attendance Overview"
                data-dashboard-widget-width="6">
                <div class="card flex-fill" data-attendance-overview-card aria-busy="false">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Attendance Overview section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Attendance Overview position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Attendance Overview</h5>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="employee-status-period-select-container">
                                <select class="form-control select2 employee-status-period-select"
                                    name="attendance_overview_period" aria-label="Attendance Overview period"
                                    data-attendance-overview-period
                                    data-attendance-overview-url="{{ url('dashboard/attendance-overview') }}"
                                    data-csrf-token="{{ csrf_token() }}">
                                    <option value="today" @selected($attendanceOverviewPeriod === 'today')>Today</option>
                                    <option value="yesterday" @selected($attendanceOverviewPeriod === 'yesterday')>Yesterday</option>
                                    <option value="this_week" @selected($attendanceOverviewPeriod === 'this_week')>This Week</option>
                                    <option value="last_week" @selected($attendanceOverviewPeriod === 'last_week')>Last Week</option>
                                    <option value="this_month" @selected($attendanceOverviewPeriod === 'this_month')>This Month</option>
                                    <option value="last_month" @selected($attendanceOverviewPeriod === 'last_month')>Last Month</option>
                                </select>
                            </div>
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Attendance Overview card width">
                                    <option value="12">1/1</option>
                                    <option value="6" selected>1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="6" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="small text-danger d-none mb-2" data-attendance-overview-feedback role="status"
                            aria-live="polite"></div>
                        <div class="chartjs-wrapper-demo position-relative mb-3">
                            <canvas id="attendance" height="200"></canvas>
                            <div class="position-absolute text-center attendance-canvas">
                                <p class="fs-13 mb-1">Total Attendance</p>
                                <h3 class="mb-0" data-attendance-overview-total
                                    data-attendance-overview-total-value="{{ $attendanceOverviewTotal }}">{{ number_format($attendanceOverviewTotal) }}</h3>
                            </div>
                        </div>
                        <p class="text-muted fs-12 mb-2">
                            Each segment shows a status count for the selected period; the center shows total attendance records.
                        </p>
                        <h6 class="mb-2">Status</h6>
                        <div class="row gx-3" data-attendance-overview-counts>
                            @foreach ([
                                'present' => ['label' => 'Present', 'icon' => 'ti-user-check', 'color' => '#03C95A'],
                                'partial_absent' => ['label' => 'Partial Absent', 'icon' => 'ti-user-exclamation', 'color' => '#FFC107'],
                                'complete_absent' => ['label' => 'Complete Absent', 'icon' => 'ti-user-x', 'color' => '#E70D0D'],
                                'leave' => ['label' => 'Leave', 'icon' => 'ti-calendar-off', 'color' => '#1B84FF'],
                                'late' => ['label' => 'Late', 'icon' => 'ti-clock-exclamation', 'color' => '#0C4B5E'],
                                'early' => ['label' => 'Early', 'icon' => 'ti-clock-down', 'color' => '#775DD0'],
                                'week_off' => ['label' => 'Week Off', 'icon' => 'ti-calendar-minus', 'color' => '#8A8D93'],
                                'overtime' => ['label' => 'Overtime', 'icon' => 'ti-clock-plus', 'color' => '#F26522'],
                            ] as $key => $status)
                                <div class="col-6">
                                    <div class="d-flex align-items-center justify-content-between border-bottom py-2">
                                        <span class="f-13">
                                            <i class="ti {{ $status['icon'] }} me-2 fs-16"
                                                style="color: {{ $status['color'] }}" aria-hidden="true"></i>
                                            {{ $status['label'] }}
                                        </span>
                                        <strong class="f-13 fw-medium text-gray-9"
                                            data-attendance-overview-count="{{ $key }}"
                                            data-attendance-overview-count-value="{{ $attendanceOverviewCounts[$key] ?? 0 }}">{{ number_format($attendanceOverviewCounts[$key] ?? 0) }}</strong>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Attendance Overview -->

            <!-- Late Coming Trend -->
            <div class="d-flex"
                data-dashboard-static-widget="late-coming-trend"
                data-dashboard-widget-label="Late Coming Trend"
                data-dashboard-widget-width="6">
                <div class="card flex-fill" data-late-coming-trend-card aria-busy="false">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Late Coming Trend section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Late Coming Trend position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Late Coming Trend</h5>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="employee-status-period-select-container">
                                <select class="form-control select2 employee-status-period-select"
                                    name="late_coming_trend_period" aria-label="Late Coming Trend period"
                                    data-late-coming-trend-period
                                    data-late-coming-trend-url="{{ url('dashboard/late-coming-trend') }}"
                                    data-csrf-token="{{ csrf_token() }}">
                                    <option value="today" @selected($lateComingTrend['lateComingTrendPeriod'] === 'today')>Today</option>
                                    <option value="yesterday" @selected($lateComingTrend['lateComingTrendPeriod'] === 'yesterday')>Yesterday</option>
                                    <option value="this_week" @selected($lateComingTrend['lateComingTrendPeriod'] === 'this_week')>This Week</option>
                                    <option value="last_week" @selected($lateComingTrend['lateComingTrendPeriod'] === 'last_week')>Last Week</option>
                                    <option value="this_month" @selected($lateComingTrend['lateComingTrendPeriod'] === 'this_month')>This Month</option>
                                    <option value="last_month" @selected($lateComingTrend['lateComingTrendPeriod'] === 'last_month')>Last Month</option>
                                </select>
                            </div>
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Late Coming Trend card width">
                                    <option value="12">1/1</option>
                                    <option value="6" selected>1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="6" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="small text-danger d-none mb-2" data-late-coming-trend-feedback role="status"
                            aria-live="polite"></div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <p class="fs-13 mb-0">Late employees</p>
                            <h3 class="mb-0" data-late-coming-trend-total>{{ number_format($lateComingTrend['lateComingTrendTotal']) }}</h3>
                        </div>
                        <div id="late-coming-trend-chart"
                            data-late-coming-trend-chart
                            data-late-coming-trend-labels="{{ e(json_encode($lateComingTrend['lateComingTrendLabels'])) }}"
                            data-late-coming-trend-series="{{ e(json_encode($lateComingTrend['lateComingTrendSeries'])) }}"
                            style="min-height: 220px;"></div>
                    </div>
                </div>
            </div>
            <!-- /Late Coming Trend -->

            <!-- Early Going Trend -->
            <div class="d-flex"
                data-dashboard-static-widget="early-going-trend"
                data-dashboard-widget-label="Early Going Trend"
                data-dashboard-widget-width="6">
                <div class="card flex-fill" data-early-going-trend-card aria-busy="false">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Early Going Trend section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Early Going Trend position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Early Going Trend</h5>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="employee-status-period-select-container">
                                <select class="form-control select2 employee-status-period-select"
                                    name="early_going_trend_period" aria-label="Early Going Trend period"
                                    data-early-going-trend-period
                                    data-early-going-trend-url="{{ url('dashboard/early-going-trend') }}"
                                    data-csrf-token="{{ csrf_token() }}">
                                    <option value="today" @selected($earlyGoingTrend['earlyGoingTrendPeriod'] === 'today')>Today</option>
                                    <option value="yesterday" @selected($earlyGoingTrend['earlyGoingTrendPeriod'] === 'yesterday')>Yesterday</option>
                                    <option value="this_week" @selected($earlyGoingTrend['earlyGoingTrendPeriod'] === 'this_week')>This Week</option>
                                    <option value="last_week" @selected($earlyGoingTrend['earlyGoingTrendPeriod'] === 'last_week')>Last Week</option>
                                    <option value="this_month" @selected($earlyGoingTrend['earlyGoingTrendPeriod'] === 'this_month')>This Month</option>
                                    <option value="last_month" @selected($earlyGoingTrend['earlyGoingTrendPeriod'] === 'last_month')>Last Month</option>
                                </select>
                            </div>
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Early Going Trend card width">
                                    <option value="12">1/1</option>
                                    <option value="6" selected>1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="6" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="small text-danger d-none mb-2" data-early-going-trend-feedback role="status"
                            aria-live="polite"></div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <p class="fs-13 mb-0">Early going employees</p>
                            <h3 class="mb-0" data-early-going-trend-total>{{ number_format($earlyGoingTrend['earlyGoingTrendTotal']) }}</h3>
                        </div>
                        <div id="early-going-trend-chart"
                            data-early-going-trend-chart
                            data-early-going-trend-labels="{{ e(json_encode($earlyGoingTrend['earlyGoingTrendLabels'])) }}"
                            data-early-going-trend-series="{{ e(json_encode($earlyGoingTrend['earlyGoingTrendSeries'])) }}"
                            style="min-height: 220px;"></div>
                    </div>
                </div>
            </div>
            <!-- /Early Going Trend -->

            <!-- Clock-In/Out -->
            <div class="d-flex" data-dashboard-static-widget="clock-in-out"
                data-dashboard-widget-label="Clock-In/Out"
                data-dashboard-widget-width="6">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap gap-2 dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Clock-In/Out section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Clock-In/Out position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-0">Clock-In/Out</h5>
                        <div class="d-flex align-items-center gap-2 dashboard-widget-header-controls">
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Clock-In/Out card width">
                                    <option value="12">1/1</option>
                                    <option value="6" selected>1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="6" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="clock-in-out-employee-list mb-2" aria-label="Employees with attendance today">
                            @forelse ($clockInOutEmployees as $employee)
                                @php($detailsId = 'clock-in-out-details-'.$employee['id'])
                                <div class="clock-in-out-employee-row mb-3 p-2 border border-dashed br-5">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <div class="d-flex align-items-center min-w-0">
                                            <a href="javascript:void(0);" class="avatar flex-shrink-0"
                                                data-clock-in-out-employee-toggle aria-expanded="false"
                                                aria-controls="{{ $detailsId }}">
                                                <img src="{{ $employee['profile_pic_url'] ?: URL::asset('build/img/profiles/avatar-24.jpg') }}"
                                                    class="rounded-circle border border-2" alt="">
                                            </a>
                                            <div class="ms-2 min-w-0">
                                                <h6 class="fs-14 fw-medium text-truncate mb-0">
                                                    <a href="javascript:void(0);" class="text-dark"
                                                        data-clock-in-out-employee-toggle aria-expanded="false"
                                                        aria-controls="{{ $detailsId }}">{{ $employee['name'] }}</a>
                                                </h6>
                                                <p class="fs-13 mb-0 text-truncate">{{ $employee['designation'] }}</p>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center flex-shrink-0">
                                            <a href="javascript:void(0);" class="link-default me-2"
                                                data-clock-in-out-employee-toggle aria-expanded="false"
                                                aria-controls="{{ $detailsId }}">
                                                <i class="ti ti-clock-share"></i>
                                            </a>
                                            <span class="fs-10 fw-medium d-inline-flex align-items-center badge badge-success me-2">
                                                <i class="ti ti-circle-filled fs-5 me-1"></i>
                                                {{ intdiv($employee['work_time'], 60) }}:{{ str_pad((string) ($employee['work_time'] % 60), 2, '0', STR_PAD_LEFT) }} Hrs
                                            </span>
                                        </div>
                                    </div>
                                    <div id="{{ $detailsId }}" class="mt-2 border br-5 p-2" hidden>
                                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                            <div>
                                                <p class="mb-1 d-inline-flex align-items-center">
                                                    <i class="ti ti-circle-filled text-success fs-5 me-1"></i>Clock In
                                                </p>
                                                <h6 class="fs-13 fw-normal mb-1">{{ $employee['in_time'] ?: '—' }}</h6>
                                            </div>
                                            <div>
                                                <p class="mb-1 d-inline-flex align-items-center">
                                                    <i class="ti ti-circle-filled text-danger fs-5 me-1"></i>Clock Out
                                                </p>
                                                <h6 class="fs-13 fw-normal mb-1">{{ $employee['out_time'] ?: '—' }}</h6>
                                            </div>
                                            <div>
                                                <p class="mb-1 d-inline-flex align-items-center">
                                                    <i class="ti ti-circle-filled text-warning fs-5 me-1"></i>Production
                                                </p>
                                                <h6 class="fs-13 fw-normal mb-1">
                                                    {{ intdiv($employee['work_time'], 60) }}:{{ str_pad((string) ($employee['work_time'] % 60), 2, '0', STR_PAD_LEFT) }} Hrs
                                                </h6>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <p class="text-muted mb-0 py-3 text-center">No employee clock-ins or clock-outs for today.</p>
                            @endforelse
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="mb-0">Late / Early</h6>
                            @if ($clockInOutStatusRecords->count() > 1)
                                <div class="d-flex align-items-center gap-1">
                                    <span class="fs-12 text-muted me-1" data-clock-in-out-status-position>1 / {{ $clockInOutStatusRecords->count() }}</span>
                                    <button type="button" class="btn btn-light btn-sm p-0 btn-icon"
                                        data-clock-in-out-status-prev aria-label="Previous attendance record">
                                        <i class="ti ti-arrow-left"></i>
                                    </button>
                                    <button type="button" class="btn btn-light btn-sm p-0 btn-icon"
                                        data-clock-in-out-status-next aria-label="Next attendance record">
                                        <i class="ti ti-arrow-right"></i>
                                    </button>
                                </div>
                            @endif
                        </div>
                        <div class="clock-in-out-status-viewport mb-2">
                            <div class="clock-in-out-status-track" data-clock-in-out-status-track>
                                @forelse ($clockInOutStatusRecords as $index => $record)
                                    <div class="clock-in-out-status-slide" data-clock-in-out-status-slide
                                        aria-hidden="{{ $index === 0 ? 'false' : 'true' }}">
                                        <div class="d-flex align-items-center justify-content-between mb-2 p-2 border border-dashed br-5">
                                            <div class="d-flex align-items-center min-w-0">
                                                <span class="avatar flex-shrink-0">
                                                    <img src="{{ $record['profile_pic_url'] ?: URL::asset('build/img/profiles/avatar-24.jpg') }}"
                                                        class="rounded-circle border border-2" alt="">
                                                </span>
                                                <div class="ms-2 min-w-0">
                                                    <h6 class="fs-14 fw-medium text-truncate mb-0">
                                                        {{ $record['name'] }}
                                                    </h6>
                                                    <p class="fs-13 mb-0 text-truncate">{{ $record['designation'] }}</p>
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center flex-shrink-0 ms-2">
                                                <a href="javascript:void(0);" class="link-default me-2">
                                                    <i class="ti ti-clock-share"></i>
                                                </a>
                                                <span class="fs-10 fw-medium d-inline-flex align-items-center badge {{ $record['status'] === 'Late' ? 'badge-danger' : 'badge-warning' }}">
                                                    <i class="ti ti-clock-hour-11 me-1"></i>
                                                    {{ $record['status'] }} ({{ $record['status_minutes'] }} Min)
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-muted mb-0 py-3 text-center">No late or early employees today.</p>
                                @endforelse
                            </div>
                        </div>
                        <a href="{{url('attendance-report')}}" class="btn btn-light btn-md w-100">View All
                            Attendance</a>
                    </div>
                </div>
            </div>
            <!-- /Clock-In/Out -->

            <!-- Leave Conflicts -->
            <div class="d-flex" data-dashboard-static-widget="leave-conflicts"
                data-dashboard-widget-label="Leave Conflicts"
                data-dashboard-widget-width="12">
                <div class="card flex-fill" data-leave-conflict-card aria-busy="false">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Leave Conflicts section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Leave Conflicts position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Leave Conflicts</h5>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div id="leave-conflict-range-form" class="d-flex align-items-center gap-2"
                                data-url="{{ url('dashboard/leave-conflicts') }}"
                                data-csrf-token="{{ csrf_token() }}">
                                <label for="leave-conflict-date-range" class="visually-hidden">Leave conflict date range</label>
                                <span class="input-icon position-relative">
                                    <span class="input-icon-addon"><i class="ti ti-calendar"></i></span>
                                    <input id="leave-conflict-date-range" type="text"
                                        class="form-control leave-conflict-date-range" readonly
                                        value="{{ \Illuminate\Support\Carbon::parse($leaveConflictStartDate)->format('d/m/Y') }} to {{ \Illuminate\Support\Carbon::parse($leaveConflictEndDate)->format('d/m/Y') }}"
                                        data-start-date="{{ $leaveConflictStartDate }}"
                                        data-end-date="{{ $leaveConflictEndDate }}">
                                </span>
                                <input type="hidden" data-leave-conflict-start value="{{ $leaveConflictStartDate }}">
                                <input type="hidden" data-leave-conflict-end value="{{ $leaveConflictEndDate }}">
                            </div>
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Leave Conflicts card width">
                                    <option value="12" selected>1/1</option>
                                    <option value="6">1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="12" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="small text-danger d-none mb-2" data-leave-conflict-feedback role="status"
                            aria-live="polite"></div>
                        <div class="leave-conflict-legend" data-leave-conflict-legend aria-label="Chart legend">
                            <span class="leave-conflict-legend-item"><i class="leave-conflict-legend-swatch"></i>Leave</span>
                            <span class="leave-conflict-legend-item"><i class="leave-conflict-legend-swatch is-conflict"></i>Overlapping leave</span>
                            <span class="text-muted" data-leave-conflict-count>{{ $leaveConflictTimeline['conflict_date_count'] }} conflict dates</span>
                        </div>
                        <div class="dashboard-chart-scroll leave-conflict-chart-viewport" data-leave-conflict-chart>
                            <div class="leave-conflict-timeline" data-leave-conflict-timeline
                                style="grid-template-columns: 220px repeat({{ count($leaveConflictTimeline['days']) }}, minmax(24px, 1fr)); min-width: {{ 220 + 24 * count($leaveConflictTimeline['days']) }}px;">
                                <div class="leave-conflict-heading">Person / leave type</div>
                                @foreach ($leaveConflictTimeline['days'] as $day)
                                    <div class="leave-conflict-day {{ $day['conflicts'] !== [] ? 'is-conflict' : '' }}"
                                        title="{{ $day['conflicts'] !== [] ? 'Overlapping leave: '.implode(', ', $day['conflicts']) : $day['date'] }}">
                                        {{ $day['label'] }}
                                    </div>
                                @endforeach
                                @forelse ($leaveConflictTimeline['rows'] as $row)
                                    <div class="leave-conflict-person">
                                        <strong>{{ $row['employee'] }}</strong>
                                        <small title="{{ collect($row['leaves'])->map(fn ($leave) => $leave['leave_type'].' · '.\Illuminate\Support\Carbon::parse($leave['from'])->format('d M').'–'.\Illuminate\Support\Carbon::parse($leave['to'])->format('d M'))->implode('; ') }}">
                                            @foreach ($row['leaves'] as $leave)
                                                {{ $loop->first ? '' : '; ' }}{{ $leave['leave_type'] }} · {{ \Illuminate\Support\Carbon::parse($leave['from'])->format('d M') }}–{{ \Illuminate\Support\Carbon::parse($leave['to'])->format('d M') }}
                                            @endforeach
                                        </small>
                                    </div>
                                    <div class="leave-conflict-track"
                                        style="grid-column: 2 / -1; grid-template-columns: repeat({{ count($leaveConflictTimeline['days']) }}, minmax(24px, 1fr));">
                                        @foreach ($row['segments'] as $segment)
                                            <span class="leave-conflict-bar {{ $segment['conflict'] ? 'is-conflict' : '' }}"
                                                style="grid-column: {{ $segment['start'] }} / {{ $segment['end'] }};"
                                                title="{{ $segment['title'] ?: $row['employee'].' — Leave' }}"
                                                aria-label="{{ $segment['title'] ?: $row['employee'].' — Leave' }}"></span>
                                        @endforeach
                                    </div>
                                @empty
                                    <p class="text-muted p-3 mb-0" style="grid-column: 1 / -1;">
                                        No pending or approved leave requests for this date range.
                                    </p>
                                @endforelse
                            </div>
                        </div>
                        <p class="text-muted fs-12 mt-3 mb-0 {{ $leaveConflictTimeline['rows'] !== [] && $leaveConflictTimeline['conflict_date_count'] === 0 ? '' : 'd-none' }}"
                            data-leave-conflict-no-overlaps>No overlapping leave requests for this date range.</p>
                    </div>
                </div>
            </div>
            <!-- /Leave Conflicts -->

        </div>

        <div class="row" id="dashboard-employee-overtime"
            data-dashboard-layout-user="{{ $currentUserId }}">
            <div class="d-flex" data-dashboard-static-widget="employee-overtime"
                data-dashboard-widget-label="Employee Overtime" data-dashboard-widget-width="12"
                data-dashboard-widget-locked="false"
                data-dashboard-layout-user="{{ $currentUserId }}" style="grid-column: span 12;">
                <div class="card flex-fill" data-overtime-widget aria-busy="false">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Employee Overtime section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Employee Overtime position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Employee Overtime</h5>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div id="employee-overtime-range-form" class="d-flex align-items-center gap-2"
                                data-chart-url="{{ url('dashboard/overtime/chart') }}"
                                data-details-url="{{ url('dashboard/overtime/details') }}"
                                data-csrf-token="{{ csrf_token() }}">
                                <label for="employee-overtime-date-range" class="visually-hidden">Employee overtime date range</label>
                                <span class="input-icon position-relative">
                                    <span class="input-icon-addon"><i class="ti ti-calendar"></i></span>
                                    <input id="employee-overtime-date-range" type="text"
                                        class="form-control leave-conflict-date-range" readonly
                                        value="{{ \Illuminate\Support\Carbon::parse($employeeOvertimeChart['start_date'])->format('d/m/Y') }} to {{ \Illuminate\Support\Carbon::parse($employeeOvertimeChart['end_date'])->format('d/m/Y') }}"
                                        data-start-date="{{ $employeeOvertimeChart['start_date'] }}"
                                        data-end-date="{{ $employeeOvertimeChart['end_date'] }}">
                                </span>
                                <input type="hidden" data-overtime-start value="{{ $employeeOvertimeChart['start_date'] }}">
                                <input type="hidden" data-overtime-end value="{{ $employeeOvertimeChart['end_date'] }}">
                            </div>
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-overtime-widget-width-select aria-label="Employee Overtime card width">
                                    <option value="12" selected>1/1</option>
                                    <option value="6">1/2</option>
                                    <option value="4">1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-overtime-widget-custom-width min="1" max="12" step="1" value="12" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <span class="text-muted fs-12 d-block mb-2" data-overtime-chart-period>{{ $employeeOvertimeChart['period'] }}</span>
                        <p class="text-muted fs-12 mb-2">Click an employee's bar to view their overtime attendance details.</p>
                        <p class="text-muted fs-12 d-none" data-overtime-chart-scroll-hint>
                            Scroll horizontally to view the remaining employees.
                        </p>
                        <div class="dashboard-chart-scroll employee-overtime-chart-viewport" data-overtime-chart-viewport>
                            <div id="employee-overtime-chart" style="min-height: 350px;"
                                data-details-url="{{ url('dashboard/overtime/details') }}"
                                data-csrf-token="{{ csrf_token() }}"
                                aria-label="Employee overtime hours for {{ $employeeOvertimeChart['period'] }}"></div>
                        </div>
                        <div class="small text-danger d-none mt-2" data-overtime-chart-error role="status"
                            aria-live="polite"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="employee-overtime-details-modal" tabindex="-1"
            aria-labelledby="employee-overtime-details-title" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="employee-overtime-details-title">Employee Overtime Details</h5>
                            <div class="small text-muted" data-overtime-details-period></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger d-none" data-overtime-details-error role="status"></div>
                        <div class="text-muted mb-2" data-overtime-details-loading>Loading overtime details...</div>
                        <div class="gridjs-head mb-3">
                            <div class="gridjs-length">
                                <label class="d-flex align-items-center gap-2 mb-0">
                                    <span>Row Per Page</span>
                                    <select class="gridjs-select gridjs-page-limit-select"
                                        data-overtime-details-per-page aria-label="Overtime records per page">
                                        <option value="10" selected>10</option>
                                        <option value="25">25</option>
                                        <option value="50">50</option>
                                        <option value="100">100</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Shift</th>
                                        <th>Shift time</th>
                                        <th>Punch in</th>
                                        <th>Punch out</th>
                                        <th>Work time</th>
                                        <th>Row OT</th>
                                        <th>Recorded OT</th>
                                        <th>Approved OT</th>
                                        <th>Status</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody data-overtime-details-rows></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="gridjs-footer d-none" data-overtime-details-pagination>
                        <div class="gridjs-pagination">
                            <div class="gridjs-summary" data-overtime-details-pagination-summary></div>
                            <div class="gridjs-pages" aria-label="Overtime records pagination"
                                data-overtime-details-pagination-links></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row" id="dashboard-widget-grid-tertiary"
            data-dashboard-layout-user="{{ $currentUserId }}">

            <!-- Employee Details -->
            <div class="col-xxl-3 col-xl-6 d-flex" data-dashboard-static-widget="employee-details"
                data-dashboard-resizable-card="employee-details"
                data-dashboard-widget-label="Employee Details" data-dashboard-widget-width="3"
                data-dashboard-widget-width-mode="custom" data-dashboard-layout-user="{{ $currentUserId }}">
                <div class="card position-relative flex-fill">
                    <div class="card-header dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Employee Details section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Employee Details position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex justify-content-start">
                                <div class="dashboard-widget-width-select-container is-custom-width">
                                    <select class="form-control select2 dashboard-widget-width-select"
                                        data-dashboard-width-select aria-label="Employee Details card width">
                                        <option value="12">1/1</option>
                                        <option value="6">1/2</option>
                                        <option value="4">1/3</option>
                                        <option value="auto">Auto</option>
                                        <option value="custom" selected>Custom</option>
                                    </select>
                                    <input type="number" class="form-control dashboard-widget-custom-width-input"
                                        data-dashboard-custom-width-input min="1" max="12" step="1" value="3"
                                        aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                                </div>
                            </div>
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <span
                                    class="avatar avatar-lg avatar-rounded border border-white border-2 flex-shrink-0 me-2 position-relative">
                                    <img src="{{ $employeeProfile['profile_pic_url'] ?: URL::asset('build/img/users/user-01.jpg') }}"
                                        alt="{{ $employeeProfile['name'] }}">
                                    <span
                                        class="position-absolute employee-verify-badge bg-white fs-14 d-inline-flex align-items-center justify-content-center rounded-circle"><i
                                            class="ti ti-discount-check-filled text-success"></i></span>
                                </span>
                                <div>
                                    <h5 class="text-gray-9 mb-1">{{ $employeeProfile['name'] }}</h5>
                                    <div class="d-flex align-items-center">
                                        <p class="text-muted fs-12 mb-0">{{ $employeeProfile['designation'] }}</p>
                                        <span class="mx-1"><i class="ti ti-point-filled text-primary"></i></span>
                                        <p class="text-muted fs-12 mb-0">{{ $employeeProfile['department'] }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body rounded-top">
                        <div class="mb-3">
                            <span class="d-block mb-1 fs-13">Phone Number</span>
                            <p class="text-gray-9">{{ $employeeProfile['phone'] }}</p>
                        </div>
                        <div class="mb-3">
                            <span class="d-block mb-1 fs-13">Email Address</span>
                            <p class="text-gray-9">{{ $employeeProfile['email'] }}</p>
                        </div>
                        <div class="mb-3">
                            <span class="d-block mb-1 fs-13">Employee Code</span>
                            <p class="text-gray-9">{{ $employeeProfile['code'] }}</p>
                        </div>
                        <div>
                            <span class="d-block mb-1 fs-13">Joined on</span>
                            <p class="text-gray-9">{{ $employeeProfile['joined_on'] }}</p>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Employee Details -->

            <!-- Leave Summary -->
            <div class="col-xxl-3 col-xl-6 d-flex" data-dashboard-static-widget="leave-summary"
                data-dashboard-resizable-card="leave-summary" data-dashboard-widget-label="Leave Details"
                data-dashboard-widget-width="3" data-dashboard-widget-width-mode="custom"
                data-dashboard-layout-user="{{ $currentUserId }}">
                <div class="card flex-fill" data-leave-details-card aria-busy="false">
                    <div class="card-header dashboard-widget-positioned-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Leave Details section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Leave Details position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex justify-content-start">
                                <div class="dashboard-widget-width-select-container is-custom-width">
                                    <select class="form-control select2 dashboard-widget-width-select"
                                        data-dashboard-width-select aria-label="Leave Details card width">
                                        <option value="12">1/1</option>
                                        <option value="6">1/2</option>
                                        <option value="4">1/3</option>
                                        <option value="auto">Auto</option>
                                        <option value="custom" selected>Custom</option>
                                    </select>
                                    <input type="number" class="form-control dashboard-widget-custom-width-input"
                                        data-dashboard-custom-width-input min="1" max="12" step="1" value="3"
                                        aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                                </div>
                            </div>
                            <div class="d-flex align-items-center justify-content-between flex-wrap row-gap-2">
                                <h5 class="mb-0">Leave Details</h5>
                                <div class="employee-status-period-select-container">
                                    <select class="form-control select2 employee-status-period-select"
                                        name="leave_details_period" aria-label="Leave Details period"
                                        data-leave-details-period
                                        data-leave-details-url="{{ url('dashboard/leave-details') }}"
                                        data-csrf-token="{{ csrf_token() }}">
                                        <option value="today" @selected($leaveDetailsPeriod === 'today')>Today</option>
                                        <option value="yesterday" @selected($leaveDetailsPeriod === 'yesterday')>Yesterday</option>
                                        <option value="this_week" @selected($leaveDetailsPeriod === 'this_week')>This Week</option>
                                        <option value="last_week" @selected($leaveDetailsPeriod === 'last_week')>Last Week</option>
                                        <option value="this_month" @selected($leaveDetailsPeriod === 'this_month')>This Month</option>
                                        <option value="last_month" @selected($leaveDetailsPeriod === 'last_month')>Last Month</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body dashboard-leave-summary-body">
                        <div class="small text-danger d-none mb-2" data-leave-details-feedback role="status"
                            aria-live="polite"></div>
                        <div class="row align-items-center">
                            <div class="col-6">
                                <div class="mb-4">
                                    <span class="d-block mb-1">Total Leaves</span>
                                    <h4 data-leave-details-total>{{ $totalLeaves }}</h4>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="mb-4">
                                    <span class="d-block mb-1">Request</span>
                                    <h4 data-leave-details-requests>{{ $pendingLeaveRequests }}</h4>
                                </div>
                            </div>
                        </div>
                        <a href="#" class="btn btn-dark w-100 mt-auto" data-bs-toggle="modal"
                            data-bs-target="#add_leaves">Apply New Leave</a>
                    </div>
                </div>
            </div>
            <!-- /Leave Summary -->

        </div>

        <div class="row">

            <!-- Jobs Applicants -->
            <div class="col-xxl-3 col-xl-6 d-flex" data-dashboard-static-widget="jobs-applicants"
                data-dashboard-resizable-card="jobs-applicants" data-dashboard-widget-label="Jobs Applicants"
                data-dashboard-widget-width="3" data-dashboard-widget-width-mode="custom"
                data-dashboard-layout-user="{{ $currentUserId }}">
                <div class="card flex-fill">
                    <div class="card-header pb-2">
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex justify-content-start">
                                <div class="dashboard-widget-width-select-container is-custom-width">
                                    <select class="form-control select2 dashboard-widget-width-select"
                                        data-dashboard-width-select aria-label="Jobs Applicants card width">
                                        <option value="12">1/1</option>
                                        <option value="6">1/2</option>
                                        <option value="4">1/3</option>
                                        <option value="auto">Auto</option>
                                        <option value="custom" selected>Custom</option>
                                    </select>
                                    <input type="number" class="form-control dashboard-widget-custom-width-input"
                                        data-dashboard-custom-width-input min="1" max="12" step="1" value="3"
                                        aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                                </div>
                            </div>
                            <div class="d-flex align-items-center justify-content-between flex-wrap">
                                <h5 class="mb-2">Jobs Applicants</h5>
                                <a href="{{url('job-list')}}" class="btn btn-light btn-md mb-2">View All</a>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <ul class="nav nav-tabs tab-style-1 nav-justified d-sm-flex d-block p-0 mb-4" role="tablist">
                            <li class="nav-item" role="presentation">
                                <a class="nav-link fw-medium" data-bs-toggle="tab" data-bs-target="#openings"
                                    aria-current="page" href="#openings" aria-selected="true" role="tab">Openings</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link fw-medium active" data-bs-toggle="tab" data-bs-target="#applicants"
                                    href="#applicants" aria-selected="false" tabindex="-1" role="tab">Applicants</a>
                            </li>
                        </ul>
                        <div class="tab-content">
                            <div class="tab-pane fade" id="openings">
                                <div class="d-flex align-items-center justify-content-between mb-4">
                                    <div class="d-flex align-items-center">
                                        <a href="#" class="avatar overflow-hidden flex-shrink-0 bg-gray-100">
                                            <img src="{{URL::asset('build/img/icons/apple.svg')}}"
                                                class="img-fluid rounded-circle w-auto h-auto" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a
                                                    href="javascript:void(0);">Senior IOS Developer</a></p>
                                            <span class="fs-12">No of Openings : 25 </span>
                                        </div>
                                    </div>
                                    <a href="javascript:void(0);"
                                        class="btn btn-light btn-sm p-0 btn-icon d-flex align-items-center justify-content-center"><i
                                            class="ti ti-edit"></i></a>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-4">
                                    <div class="d-flex align-items-center">
                                        <a href="#" class="avatar overflow-hidden flex-shrink-0 bg-gray-100">
                                            <img src="{{URL::asset('build/img/icons/php.svg')}}"
                                                class="img-fluid w-auto h-auto" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a
                                                    href="javascript:void(0);">Junior PHP Developer</a></p>
                                            <span class="fs-12">No of Openings : 20 </span>
                                        </div>
                                    </div>
                                    <a href="javascript:void(0);"
                                        class="btn btn-light btn-sm p-0 btn-icon d-flex align-items-center justify-content-center"><i
                                            class="ti ti-edit"></i></a>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-4">
                                    <div class="d-flex align-items-center">
                                        <a href="#" class="avatar overflow-hidden flex-shrink-0 bg-gray-100">
                                            <img src="{{URL::asset('build/img/icons/react.svg')}}"
                                                class="img-fluid w-auto h-auto" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a
                                                    href="javascript:void(0);">Junior React Developer </a></p>
                                            <span class="fs-12">No of Openings : 30 </span>
                                        </div>
                                    </div>
                                    <a href="javascript:void(0);"
                                        class="btn btn-light btn-sm p-0 btn-icon d-flex align-items-center justify-content-center"><i
                                            class="ti ti-edit"></i></a>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-0">
                                    <div class="d-flex align-items-center">
                                        <a href="#" class="avatar overflow-hidden flex-shrink-0 bg-gray-100">
                                            <img src="{{URL::asset('build/img/icons/laravel-icon.svg')}}"
                                                class="img-fluid w-auto h-auto" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a
                                                    href="javascript:void(0);">Senior Laravel Developer</a></p>
                                            <span class="fs-12">No of Openings : 40 </span>
                                        </div>
                                    </div>
                                    <a href="javascript:void(0);"
                                        class="btn btn-light btn-sm p-0 btn-icon d-flex align-items-center justify-content-center"><i
                                            class="ti ti-edit"></i></a>
                                </div>
                            </div>
                            <div class="tab-pane fade show active" id="applicants">
                                <div class="d-flex align-items-center justify-content-between mb-4">
                                    <div class="d-flex align-items-center">
                                        <a href="#" class="avatar overflow-hidden flex-shrink-0">
                                            <img src="{{URL::asset('build/img/users/user-09.jpg')}}"
                                                class="img-fluid rounded-circle" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a href="#">Brian
                                                    Villalobos</a></p>
                                            <span class="fs-13 d-inline-flex align-items-center">Exp : 5+
                                                Years<i
                                                    class="ti ti-circle-filled fs-4 mx-2 text-primary"></i>USA</span>
                                        </div>
                                    </div>
                                    <span class="badge badge-secondary badge-xs">UI/UX Designer</span>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-4">
                                    <div class="d-flex align-items-center">
                                        <a href="#" class="avatar overflow-hidden flex-shrink-0">
                                            <img src="{{URL::asset('build/img/users/user-32.jpg')}}"
                                                class="img-fluid rounded-circle" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a href="#">Anthony
                                                    Lewis</a></p>
                                            <span class="fs-13 d-inline-flex align-items-center">Exp : 4+
                                                Years<i
                                                    class="ti ti-circle-filled fs-4 mx-2 text-primary"></i>USA</span>
                                        </div>
                                    </div>
                                    <span class="badge badge-info badge-xs">Python Developer</span>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-4">
                                    <div class="d-flex align-items-center">
                                        <a href="#" class="avatar overflow-hidden flex-shrink-0">
                                            <img src="{{URL::asset('build/img/users/user-32.jpg')}}"
                                                class="img-fluid rounded-circle" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a href="#">Stephan
                                                    Peralt</a></p>
                                            <span class="fs-13 d-inline-flex align-items-center">Exp : 6+
                                                Years<i
                                                    class="ti ti-circle-filled fs-4 mx-2 text-primary"></i>USA</span>
                                        </div>
                                    </div>
                                    <span class="badge badge-pink badge-xs">Android Developer</span>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-0">
                                    <div class="d-flex align-items-center">
                                        <a href="javascript:void(0);" class="avatar overflow-hidden flex-shrink-0">
                                            <img src="{{URL::asset('build/img/users/user-34.jpg')}}"
                                                class="img-fluid rounded-circle" alt="img">
                                        </a>
                                        <div class="ms-2 overflow-hidden">
                                            <p class="text-dark fw-medium text-truncate mb-0"><a
                                                    href="javascript:void(0);">Doglas Martini</a></p>
                                            <span class="fs-13 d-inline-flex align-items-center">Exp : 2+
                                                Years<i
                                                    class="ti ti-circle-filled fs-4 mx-2 text-primary"></i>USA</span>
                                        </div>
                                    </div>
                                    <span class="badge badge-purple badge-xs">React Developer</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Jobs Applicants -->

            <!-- Employees -->
            <div class="col-xxl-3 col-xl-6 d-flex" data-dashboard-static-widget="employees"
                data-dashboard-resizable-card="employees" data-dashboard-widget-label="Employees"
                data-dashboard-widget-width="3" data-dashboard-widget-width-mode="custom"
                data-dashboard-layout-user="{{ $currentUserId }}">
                <div class="card flex-fill">
                    <div class="card-header pb-2">
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex justify-content-start">
                                <div class="dashboard-widget-width-select-container is-custom-width">
                                    <select class="form-control select2 dashboard-widget-width-select"
                                        data-dashboard-width-select aria-label="Employees card width">
                                        <option value="12">1/1</option>
                                        <option value="6">1/2</option>
                                        <option value="4">1/3</option>
                                        <option value="auto">Auto</option>
                                        <option value="custom" selected>Custom</option>
                                    </select>
                                    <input type="number" class="form-control dashboard-widget-custom-width-input"
                                        data-dashboard-custom-width-input min="1" max="12" step="1" value="3"
                                        aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                                </div>
                            </div>
                            <div class="d-flex align-items-center justify-content-between flex-wrap">
                                <h5 class="mb-2">Employees</h5>
                                <a href="{{url('employees')}}" class="btn btn-light btn-md mb-2">View All</a>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0 employee-table">
                        <div class="table-responsive">
                            <table class="table table-nowrap mb-0">
                                <tbody>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <a href="javascript:void(0);" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-32.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="javascript:void(0);">Anthony
                                                            Lewis</a></h6>
                                                    <span class="fs-12">Finance</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <span class="badge badge-secondary-transparent badge-xs">
                                                Finance
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <a href="#" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-09.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="#">Brian Villalobos</a></h6>
                                                    <span class="fs-12">PHP Developer</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <span class="badge badge-danger-transparent badge-xs">Development</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <a href="#" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-01.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="#">Stephan Peralt</a></h6>
                                                    <span class="fs-12">Executive</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <span class="badge badge-info-transparent badge-xs">Marketing</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <a href="javascript:void(0);" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-34.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="javascript:void(0);">Doglas
                                                            Martini</a></h6>
                                                    <span class="fs-12">Project Manager</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <span class="badge badge-purple-transparent badge-xs">Manager</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="border-0">
                                            <div class="d-flex align-items-center">
                                                <a href="javascript:void(0);" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-37.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="javascript:void(0);">Anthony
                                                            Lewis</a></h6>
                                                    <span class="fs-12">UI/UX Designer</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="border-0 text-end">
                                            <span class="badge badge-pink-transparent badge-xs">UI/UX
                                                Design</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Employees -->

            <!-- Todo -->
            <div class="col-xxl-3 col-xl-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                        <h5 class="mb-2">Todo</h5>
                        <div class="d-flex align-items-center">
                            <div class="dropdown mb-2 me-2">
                                <a href="javascript:void(0);"
                                    class="border btn btn-white btn-md d-inline-flex align-items-center"
                                    data-bs-toggle="dropdown">
                                    <i class="ti ti-calendar me-1 fs-14"></i>Today
                                </a>
                                <ul class="dropdown-menu  dropdown-menu-end p-3">
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Month</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Week</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Today</a>
                                    </li>
                                </ul>
                            </div>
                            <a href="#"
                                class="btn btn-primary btn-icon btn-xs rounded-circle d-flex align-items-center justify-content-center p-0 mb-2"
                                data-bs-toggle="modal" data-bs-target="#add_todo"><i class="ti ti-plus fs-16"></i></a>
                        </div>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-between">
                        <div class="d-flex align-items-center todo-item border bg-white p-2 br-5">
                            <i class="ti ti-grid-dots me-2"></i>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="todo1">
                                <label class="form-check-label fw-medium" for="todo1">Add Holidays</label>
                            </div>
                        </div>
                        <div class="d-flex align-items-center todo-item border p-2 br-5 bg-primary-transparent">
                            <i class="ti ti-grid-dots me-2"></i>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="todo2">
                                <label class="form-check-label fw-medium" for="todo2">Add Meeting to
                                    Client</label>
                            </div>
                        </div>
                        <div class="d-flex align-items-center todo-item border p-2 br-5 bg-danger-transparent">
                            <i class="ti ti-grid-dots me-2"></i>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="todo3">
                                <label class="form-check-label fw-medium" for="todo3">Chat with Adrian</label>
                            </div>
                        </div>
                        <div class="d-flex align-items-center todo-item border p-2 br-5 bg-purple-transparent">
                            <i class="ti ti-grid-dots me-2"></i>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="todo4">
                                <label class="form-check-label fw-medium" for="todo4">Management Call</label>
                            </div>
                        </div>
                        <div class="d-flex align-items-center todo-item border p-2 br-5 bg-info-transparent">
                            <i class="ti ti-grid-dots me-2"></i>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="todo5">
                                <label class="form-check-label fw-medium" for="todo5">Add Payroll</label>
                            </div>
                        </div>
                        <div class="d-flex align-items-center todo-item border p-2 br-5 bg-warning-transparent">
                            <i class="ti ti-grid-dots me-2"></i>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="todo6">
                                <label class="form-check-label fw-medium" for="todo6">Add Policy for Increment
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Todo -->

        </div>

        <div class="row">

            <!-- Sales Overview -->
            <div class="col-xl-7 d-flex">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                        <h5 class="mb-2">Sales Overview</h5>
                        <div class="d-flex align-items-center">
                            <div class="dropdown mb-2">
                                <a href="javascript:void(0);"
                                    class="dropdown-toggle dropdown-sm btn btn-white border-0 btn-sm d-inline-flex align-items-center fs-13 me-2"
                                    data-bs-toggle="dropdown">
                                    All Departments
                                </a>
                                <ul class="dropdown-menu  dropdown-menu-end p-3">
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">UI/UX
                                            Designer</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">HR
                                            Manager</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Junior
                                            Tester</a>
                                    </li>
                                </ul>
                            </div>
                            <div class="dropdown mb-2">
                                <a href="javascript:void(0);"
                                    class="border btn btn-white btn-md d-inline-flex align-items-center"
                                    data-bs-toggle="dropdown">
                                    <i class="ti ti-calendar me-1 fs-14"></i>Today
                                </a>
                                <ul class="dropdown-menu  dropdown-menu-end p-3">
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Month</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Week</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Today</a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="card-body pb-0">
                        <div class="d-flex align-items-center justify-content-between flex-wrap">
                            <div class="d-flex align-items-center mb-1">
                                <p class="fs-13 text-gray-9 me-3 mb-0"><i
                                        class="ti ti-square-rounded-filled me-2 text-primary"></i>Income</p>
                                <p class="fs-13 text-gray-9 mb-0"><i
                                        class="ti ti-square-rounded-filled me-2 text-gray-2"></i>Expenses</p>
                            </div>
                            <p class="fs-13 mb-1">Last Updated at 11:30PM</p>
                        </div>
                        <div id="sales-income"></div>
                    </div>
                </div>
            </div>
            <!-- /Sales Overview -->

            <!-- Invoices -->
            <div class="col-xl-5 d-flex">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                        <h5 class="mb-2">Invoices</h5>
                        <div class="d-flex align-items-center">
                            <div class="dropdown mb-2">
                                <a href="javascript:void(0);"
                                    class="dropdown-toggle dropdown-sm btn btn-white btn-sm d-inline-flex align-items-center fs-13 me-2 border-0"
                                    data-bs-toggle="dropdown">
                                    Invoices
                                </a>
                                <ul class="dropdown-menu  dropdown-menu-end p-3">
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Invoices</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Paid</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Unpaid</a>
                                    </li>
                                </ul>
                            </div>
                            <div class="dropdown mb-2">
                                <a href="javascript:void(0);"
                                    class="border btn btn-white btn-md d-inline-flex align-items-center"
                                    data-bs-toggle="dropdown">
                                    <i class="ti ti-calendar me-1 fs-14"></i>This Week
                                </a>
                                <ul class="dropdown-menu  dropdown-menu-end p-3">
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Month</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Week</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Today</a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="card-body pt-2">
                        <div class="table-responsive pt-1">
                            <table class="table table-nowrap table-borderless mb-0">
                                <tbody>
                                    <tr>
                                        <td class="px-0">
                                            <div class="d-flex align-items-center">
                                                <a href="{{url('invoice-details')}}" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-39.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="{{url('invoice-details')}}">Redesign
                                                            Website</a>
                                                    </h6>
                                                    <span class="fs-13 d-inline-flex align-items-center">#INVOO2<i
                                                            class="ti ti-circle-filled fs-4 mx-1 text-primary"></i>Logistics</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="fs-13 mb-1">Payment</p>
                                            <h6 class="fw-medium">$3560</h6>
                                        </td>
                                        <td class="px-0 text-end">
                                            <span
                                                class="badge badge-danger-transparent badge-xs d-inline-flex align-items-center"><i
                                                    class="ti ti-circle-filled fs-5 me-1"></i>Unpaid</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-0">
                                            <div class="d-flex align-items-center">
                                                <a href="{{url('invoice-details')}}" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-40.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="{{url('invoice-details')}}">Module
                                                            Completion</a></h6>
                                                    <span class="fs-13 d-inline-flex align-items-center">#INVOO5<i
                                                            class="ti ti-circle-filled fs-4 mx-1 text-primary"></i>Yip
                                                        Corp</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="fs-13 mb-1">Payment</p>
                                            <h6 class="fw-medium">$4175</h6>
                                        </td>
                                        <td class="px-0 text-end">
                                            <span
                                                class="badge badge-danger-transparent badge-xs d-inline-flex align-items-center"><i
                                                    class="ti ti-circle-filled fs-5 me-1"></i>Unpaid</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-0">
                                            <div class="d-flex align-items-center">
                                                <a href="{{url('invoice-details')}}" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-55.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="{{url('invoice-details')}}">Change
                                                            on Emp Module</a></h6>
                                                    <span class="fs-13 d-inline-flex align-items-center">#INVOO3<i
                                                            class="ti ti-circle-filled fs-4 mx-1 text-primary"></i>Ignis
                                                        LLP</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="fs-13 mb-1">Payment</p>
                                            <h6 class="fw-medium">$6985</h6>
                                        </td>
                                        <td class="px-0 text-end">
                                            <span
                                                class="badge badge-danger-transparent badge-xs d-inline-flex align-items-center"><i
                                                    class="ti ti-circle-filled fs-5 me-1"></i>Unpaid</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-0">
                                            <div class="d-flex align-items-center">
                                                <a href="{{url('invoice-details')}}" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-42.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="{{url('invoice-details')}}">Changes
                                                            on the Board</a></h6>
                                                    <span class="fs-13 d-inline-flex align-items-center">#INVOO2<i
                                                            class="ti ti-circle-filled fs-4 mx-1 text-primary"></i>Ignis
                                                        LLP</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="fs-13 mb-1">Payment</p>
                                            <h6 class="fw-medium">$1457</h6>
                                        </td>
                                        <td class="px-0 text-end">
                                            <span
                                                class="badge badge-danger-transparent badge-xs d-inline-flex align-items-center"><i
                                                    class="ti ti-circle-filled fs-5 me-1"></i>Unpaid</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-0">
                                            <div class="d-flex align-items-center">
                                                <a href="{{url('invoice-details')}}" class="avatar">
                                                    <img src="{{URL::asset('build/img/users/user-44.jpg')}}"
                                                        class="img-fluid rounded-circle" alt="img">
                                                </a>
                                                <div class="ms-2">
                                                    <h6 class="fw-medium"><a href="{{url('invoice-details')}}">Hospital
                                                            Management</a>
                                                    </h6>
                                                    <span class="fs-13 d-inline-flex align-items-center">#INVOO6<i
                                                            class="ti ti-circle-filled fs-4 mx-1 text-primary"></i>HCL
                                                        Corp</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="fs-13 mb-1">Payment</p>
                                            <h6 class="fw-medium">$6458</h6>
                                        </td>
                                        <td class="px-0 text-end">
                                            <span
                                                class="badge badge-success-transparent badge-xs d-inline-flex align-items-center"><i
                                                    class="ti ti-circle-filled fs-5 me-1"></i>Paid</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <a href="{{url('invoice')}}" class="btn btn-light btn-md w-100 mt-2">View All</a>
                    </div>
                </div>
            </div>
            <!-- /Invoices -->

        </div>

        <div class="row">

            <!-- Projects -->
            <div class="col-xxl-8 col-xl-7 d-flex">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                        <h5 class="mb-2">Projects</h5>
                        <div class="d-flex align-items-center">
                            <div class="dropdown mb-2">
                                <a href="javascript:void(0);"
                                    class="border btn btn-white btn-md d-inline-flex align-items-center"
                                    data-bs-toggle="dropdown">
                                    <i class="ti ti-calendar me-1 fs-14"></i>September
                                </a>
                                <ul class="dropdown-menu  dropdown-menu-end p-3">
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Month</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Week</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Today</a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-nowrap mb-0">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Team</th>
                                        <th>Hours</th>
                                        <th>Priority</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><a href="{{url('project-details')}}" class="link-default">PRO-001</a></td>
                                        <td>
                                            <h6 class="fw-medium"><a href="{{url('project-details')}}">Office
                                                    Management App</a></h6>
                                        </td>
                                        <td>
                                            <div class="avatar-list-stacked avatar-group-sm">
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-02.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-03.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-05.jpg')}}"
                                                        alt="img">
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="mb-1">15/255 Hrs</p>
                                            <div class="progress progress-xs w-100" role="progressbar"
                                                aria-valuenow="40" aria-valuemin="0" aria-valuemax="100">
                                                <div class="progress-bar bg-primary" style="width: 40%"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-danger d-inline-flex align-items-center badge-xs">
                                                <i class="ti ti-point-filled me-1"></i>High
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><a href="{{url('project-details')}}" class="link-default">PRO-002</a></td>
                                        <td>
                                            <h6 class="fw-medium"><a href="{{url('project-details')}}">Clinic
                                                    Management </a></h6>
                                        </td>
                                        <td>
                                            <div class="avatar-list-stacked avatar-group-sm">
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-06.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-07.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-08.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <a class="avatar bg-primary avatar-rounded text-fixed-white fs-10 fw-medium"
                                                    href="javascript:void(0);">
                                                    +1
                                                </a>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="mb-1">15/255 Hrs</p>
                                            <div class="progress progress-xs w-100" role="progressbar"
                                                aria-valuenow="40" aria-valuemin="0" aria-valuemax="100">
                                                <div class="progress-bar bg-primary" style="width: 40%"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-success d-inline-flex align-items-center badge-xs">
                                                <i class="ti ti-point-filled me-1"></i>Low
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><a href="{{url('project-details')}}" class="link-default">PRO-003</a></td>
                                        <td>
                                            <h6 class="fw-medium"><a href="{{url('project-details')}}">Educational
                                                    Platform</a></h6>
                                        </td>
                                        <td>
                                            <div class="avatar-list-stacked avatar-group-sm">
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-06.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-08.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-09.jpg')}}"
                                                        alt="img">
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="mb-1">40/255 Hrs</p>
                                            <div class="progress progress-xs w-100" role="progressbar"
                                                aria-valuenow="50" aria-valuemin="0" aria-valuemax="100">
                                                <div class="progress-bar bg-primary" style="width: 50%"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-pink d-inline-flex align-items-center badge-xs">
                                                <i class="ti ti-point-filled me-1"></i>Medium
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><a href="{{url('project-details')}}" class="link-default">PRO-004</a></td>
                                        <td>
                                            <h6 class="fw-medium"><a href="{{url('project-details')}}">Chat & Call
                                                    Mobile App</a></h6>
                                        </td>
                                        <td>
                                            <div class="avatar-list-stacked avatar-group-sm">
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-11.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-12.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-13.jpg')}}"
                                                        alt="img">
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="mb-1">35/155 Hrs</p>
                                            <div class="progress progress-xs w-100" role="progressbar"
                                                aria-valuenow="50" aria-valuemin="0" aria-valuemax="100">
                                                <div class="progress-bar bg-primary" style="width: 50%"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-danger d-inline-flex align-items-center badge-xs">
                                                <i class="ti ti-point-filled me-1"></i>High
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><a href="{{url('project-details')}}" class="link-default">PRO-005</a></td>
                                        <td>
                                            <h6 class="fw-medium"><a href="{{url('project-details')}}">Travel Planning
                                                    Website</a></h6>
                                        </td>
                                        <td>
                                            <div class="avatar-list-stacked avatar-group-sm">
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-17.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-18.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-19.jpg')}}"
                                                        alt="img">
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="mb-1">50/235 Hrs</p>
                                            <div class="progress progress-xs w-100" role="progressbar"
                                                aria-valuenow="50" aria-valuemin="0" aria-valuemax="100">
                                                <div class="progress-bar bg-primary" style="width: 50%"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-pink d-inline-flex align-items-center badge-xs">
                                                <i class="ti ti-point-filled me-1"></i>Medium
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><a href="{{url('project-details')}}" class="link-default">PRO-006</a></td>
                                        <td>
                                            <h6 class="fw-medium"><a href="{{url('project-details')}}">Service Booking
                                                    Software</a></h6>
                                        </td>
                                        <td>
                                            <div class="avatar-list-stacked avatar-group-sm">
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-06.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-08.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-09.jpg')}}"
                                                        alt="img">
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="mb-1">40/255 Hrs</p>
                                            <div class="progress progress-xs w-100" role="progressbar"
                                                aria-valuenow="50" aria-valuemin="0" aria-valuemax="100">
                                                <div class="progress-bar bg-primary" style="width: 50%"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-success d-inline-flex align-items-center badge-xs">
                                                <i class="ti ti-point-filled me-1"></i>Low
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="border-0"><a href="{{url('project-details')}}"
                                                class="link-default">PRO-008</a></td>
                                        <td class="border-0">
                                            <h6 class="fw-medium"><a href="{{url('project-details')}}">Travel Planning
                                                    Website</a></h6>
                                        </td>
                                        <td class="border-0">
                                            <div class="avatar-list-stacked avatar-group-sm">
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-15.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-16.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <span class="avatar avatar-rounded">
                                                    <img class="border border-white"
                                                        src="{{URL::asset('build/img/profiles/avatar-17.jpg')}}"
                                                        alt="img">
                                                </span>
                                                <a class="avatar bg-primary avatar-rounded text-fixed-white fs-10 fw-medium"
                                                    href="javascript:void(0);">
                                                    +2
                                                </a>
                                            </div>
                                        </td>
                                        <td class="border-0">
                                            <p class="mb-1">15/255 Hrs</p>
                                            <div class="progress progress-xs w-100" role="progressbar"
                                                aria-valuenow="45" aria-valuemin="0" aria-valuemax="100">
                                                <div class="progress-bar bg-primary" style="width: 45%"></div>
                                            </div>
                                        </td>
                                        <td class="border-0">
                                            <span class="badge badge-pink d-inline-flex align-items-center badge-xs">
                                                <i class="ti ti-point-filled me-1"></i>Medium
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Projects -->

            <!-- Tasks Statistics -->
            <div class="col-xxl-4 col-xl-5 d-flex">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap">
                        <h5 class="mb-2">Tasks Statistics</h5>
                        <div class="d-flex align-items-center">
                            <div class="dropdown mb-2">
                                <a href="javascript:void(0);"
                                    class="border btn btn-white btn-md d-inline-flex align-items-center"
                                    data-bs-toggle="dropdown">
                                    <i class="ti ti-calendar me-1 fs-14"></i>This Week
                                </a>
                                <ul class="dropdown-menu  dropdown-menu-end p-3">
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Month</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">This
                                            Week</a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" class="dropdown-item rounded-1">Today</a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="chartjs-wrapper-demo position-relative mb-4">
                            <canvas id="mySemiDonutChart" height="190"></canvas>
                            <div class="position-absolute text-center attendance-canvas">
                                <p class="fs-13 mb-1">Total Tasks</p>
                                <h3>124/165</h3>
                            </div>
                        </div>
                        <div class="d-flex align-items-center flex-wrap">
                            <div class="border-end text-center me-2 pe-2 mb-3">
                                <p class="fs-13 d-inline-flex align-items-center mb-1"><i
                                        class="ti ti-circle-filled fs-10 me-1 text-warning"></i>Ongoing</p>
                                <h5>24%</h5>
                            </div>
                            <div class="border-end text-center me-2 pe-2 mb-3">
                                <p class="fs-13 d-inline-flex align-items-center mb-1"><i
                                        class="ti ti-circle-filled fs-10 me-1 text-info"></i>On Hold </p>
                                <h5>10%</h5>
                            </div>
                            <div class="border-end text-center me-2 pe-2 mb-3">
                                <p class="fs-13 d-inline-flex align-items-center mb-1"><i
                                        class="ti ti-circle-filled fs-10 me-1 text-danger"></i>Overdue</p>
                                <h5>16%</h5>
                            </div>
                            <div class="text-center me-2 pe-2 mb-3">
                                <p class="fs-13 d-inline-flex align-items-center mb-1"><i
                                        class="ti ti-circle-filled fs-10 me-1 text-success"></i>Ongoing</p>
                                <h5>40%</h5>
                            </div>
                        </div>
                        <div class="bg-dark br-5 p-3 pb-0 d-flex align-items-center justify-content-between hrs-card">
                            <div class="mb-2">
                                <h4 class="text-success">389/689 hrs</h4>
                                <p class="fs-13 mb-0">Spent on Overall Tasks This Week</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Tasks Statistics -->

        </div>

        <div class="row" id="dashboard-widget-grid-quaternary"
            data-dashboard-layout-user="{{ $currentUserId }}">

            <!-- Schedules -->
            <div class="col-xxl-4 d-flex" data-dashboard-static-widget="schedules"
                data-dashboard-resizable-card="schedules"
                data-dashboard-widget-label="Schedules" data-dashboard-widget-width="4"
                data-dashboard-widget-locked="false" data-dashboard-layout-user="{{ $currentUserId }}">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header dashboard-static-widget-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Schedules section" title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Schedules position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <div class="dashboard-widget-title-group">
                            <h5 class="mb-2">Schedules</h5>
                            <a href="{{url('candidates')}}" class="btn btn-light btn-md mb-2">View All</a>
                        </div>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Schedules card width">
                                    <option value="12">1/1</option>
                                    <option value="6">1/2</option>
                                    <option value="4" selected>1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="4" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="bg-light p-3 br-5 mb-4">
                            <span class="badge badge-secondary badge-xs mb-1">UI/ UX Designer</span>
                            <h6 class="mb-2 text-truncate">Interview Candidates - UI/UX Designer</h6>
                            <div class="d-flex align-items-center flex-wrap">
                                <p class="fs-13 mb-1 me-2"><i class="ti ti-calendar-event me-2"></i>Thu, 15 Feb
                                    2025</p>
                                <p class="fs-13 mb-1"><i class="ti ti-clock-hour-11 me-2"></i>01:00 PM - 02:20
                                    PM</p>
                            </div>
                            <div class="d-flex align-items-center justify-content-between border-top mt-2 pt-3">
                                <div class="avatar-list-stacked avatar-group-sm">
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-49.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-13.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-11.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-22.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-58.jpg')}}" alt="img">
                                    </span>
                                    <a class="avatar bg-primary avatar-rounded text-fixed-white fs-10 fw-medium"
                                        href="javascript:void(0);">
                                        +3
                                    </a>
                                </div>
                                <a href="#" class="btn btn-white">Join Meeting</a>
                            </div>
                        </div>
                        <div class="bg-light p-3 br-5 mb-0">
                            <span class="badge badge-dark badge-xs mb-1">IOS Developer</span>
                            <h6 class="mb-2 text-truncate">Interview Candidates - IOS Developer</h6>
                            <div class="d-flex align-items-center flex-wrap">
                                <p class="fs-13 mb-1 me-2"><i class="ti ti-calendar-event me-2"></i>Thu, 15 Feb
                                    2025</p>
                                <p class="fs-13 mb-1"><i class="ti ti-clock-hour-11 me-2"></i>02:00 PM - 04:20
                                    PM</p>
                            </div>
                            <div class="d-flex align-items-center justify-content-between border-top mt-2 pt-3">
                                <div class="avatar-list-stacked avatar-group-sm">
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-49.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-13.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-11.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-22.jpg')}}" alt="img">
                                    </span>
                                    <span class="avatar avatar-rounded">
                                        <img class="border border-white"
                                            src="{{URL::asset('build/img/users/user-58.jpg')}}" alt="img">
                                    </span>
                                    <a class="avatar bg-primary avatar-rounded text-fixed-white fs-10 fw-medium"
                                        href="javascript:void(0);">
                                        +3
                                    </a>
                                </div>
                                <a href="#" class="btn btn-white">Join Meeting</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Schedules -->

            <!-- Recent Activities -->
            <div class="col-xxl-4 col-xl-6 d-flex" data-dashboard-static-widget="recent-activities"
                data-dashboard-resizable-card="recent-activities"
                data-dashboard-widget-label="Recent Activities" data-dashboard-widget-width="4"
                data-dashboard-widget-locked="false" data-dashboard-layout-user="{{ $currentUserId }}">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header dashboard-static-widget-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Recent Activities section"
                                title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Recent Activities position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <div class="dashboard-widget-title-group">
                            <h5 class="mb-2">Recent Activities</h5>
                            <a href="{{url('activity')}}" class="btn btn-light btn-md mb-2">View All</a>
                        </div>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Recent Activities card width">
                                    <option value="12">1/1</option>
                                    <option value="6">1/2</option>
                                    <option value="4" selected>1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="4" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="recent-item">
                            <div class="d-flex justify-content-between">
                                <div class="d-flex align-items-center w-100">
                                    <a href="javscript:void(0);" class="avatar  flex-shrink-0">
                                        <img src="{{URL::asset('build/img/users/user-38.jpg')}}" class="rounded-circle"
                                            alt="img">
                                    </a>
                                    <div class="ms-2 flex-fill">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <h6 class="fs-medium text-truncate"><a href="javscript:void(0);">Matt
                                                    Morgan</a></h6>
                                            <p class="fs-13">05:30 PM</p>
                                        </div>
                                        <p class="fs-13">Added New Project <span class="text-primary">HRMS
                                                Dashboard</span></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="recent-item">
                            <div class="d-flex justify-content-between">
                                <div class="d-flex align-items-center w-100">
                                    <a href="javscript:void(0);" class="avatar  flex-shrink-0">
                                        <img src="{{URL::asset('build/img/users/user-01.jpg')}}" class="rounded-circle"
                                            alt="img">
                                    </a>
                                    <div class="ms-2 flex-fill">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <h6 class="fs-medium text-truncate"><a href="javscript:void(0);">Jay
                                                    Ze</a></h6>
                                            <p class="fs-13">05:00 PM</p>
                                        </div>
                                        <p class="fs-13">Commented on Uploaded Document</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="recent-item">
                            <div class="d-flex justify-content-between">
                                <div class="d-flex align-items-center w-100">
                                    <a href="javscript:void(0);" class="avatar  flex-shrink-0">
                                        <img src="{{URL::asset('build/img/users/user-19.jpg')}}" class="rounded-circle"
                                            alt="img">
                                    </a>
                                    <div class="ms-2 flex-fill">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <h6 class="fs-medium text-truncate"><a href="javscript:void(0);">Mary
                                                    Donald</a></h6>
                                            <p class="fs-13">05:30 PM</p>
                                        </div>
                                        <p class="fs-13">Approved Task Projects</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="recent-item">
                            <div class="d-flex justify-content-between">
                                <div class="d-flex align-items-center w-100">
                                    <a href="javscript:void(0);" class="avatar  flex-shrink-0">
                                        <img src="{{URL::asset('build/img/users/user-11.jpg')}}" class="rounded-circle"
                                            alt="img">
                                    </a>
                                    <div class="ms-2 flex-fill">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <h6 class="fs-medium text-truncate"><a href="javscript:void(0);">George
                                                    David</a></h6>
                                            <p class="fs-13">06:00 PM</p>
                                        </div>
                                        <p class="fs-13">Requesting Access to Module Tickets</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="recent-item">
                            <div class="d-flex justify-content-between">
                                <div class="d-flex align-items-center w-100">
                                    <a href="javscript:void(0);" class="avatar  flex-shrink-0">
                                        <img src="{{URL::asset('build/img/users/user-20.jpg')}}" class="rounded-circle"
                                            alt="img">
                                    </a>
                                    <div class="ms-2 flex-fill">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <h6 class="fs-medium text-truncate"><a href="javscript:void(0);">Aaron
                                                    Zeen</a></h6>
                                            <p class="fs-13">06:30 PM</p>
                                        </div>
                                        <p class="fs-13">Downloaded App Reportss</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="recent-item">
                            <div class="d-flex justify-content-between">
                                <div class="d-flex align-items-center w-100">
                                    <a href="javscript:void(0);" class="avatar  flex-shrink-0">
                                        <img src="{{URL::asset('build/img/users/user-08.jpg')}}" class="rounded-circle"
                                            alt="img">
                                    </a>
                                    <div class="ms-2 flex-fill">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <h6 class="fs-medium text-truncate"><a href="javscript:void(0);">Hendry
                                                    Daniel</a></h6>
                                            <p class="fs-13">05:30 PM</p>
                                        </div>
                                        <p class="fs-13">Completed New Project <span>HMS</span></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Recent Activities -->

            <!-- Birthdays -->
            <div class="col-xxl-4 col-xl-6 d-flex" data-dashboard-static-widget="birthdays"
                data-dashboard-resizable-card="birthdays"
                data-dashboard-widget-label="Birthdays" data-dashboard-widget-width="4"
                data-dashboard-widget-locked="false" data-dashboard-layout-user="{{ $currentUserId }}">
                <div class="card flex-fill">
                    <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header dashboard-static-widget-header">
                        <div class="dashboard-widget-position-controls">
                            <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                data-dashboard-drag-handle aria-label="Move Birthdays section" title="Drag to move">
                                <i class="ti ti-grip-vertical"></i>
                            </button>
                            <button type="button" class="btn btn-white border btn-sm"
                                data-dashboard-widget-lock aria-label="Lock Birthdays position"
                                aria-pressed="false" title="Lock position">
                                <i class="ti ti-lock-open"></i>
                            </button>
                        </div>
                        <h5 class="mb-2">Birthdays</h5>
                        <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                            <div class="dashboard-widget-width-select-container">
                                <select class="form-control select2 dashboard-widget-width-select"
                                    data-dashboard-width-select aria-label="Birthdays card width">
                                    <option value="12">1/1</option>
                                    <option value="6">1/2</option>
                                    <option value="4" selected>1/3</option>
                                    <option value="auto">Auto</option>
                                    <option value="custom">Custom</option>
                                </select>
                                <input type="number" class="form-control dashboard-widget-custom-width-input"
                                    data-dashboard-custom-width-input min="1" max="12" step="1" value="4" required hidden
                                    aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                            </div>
                        </div>
                    </div>
                    <div class="card-body pb-1"
                        data-birthday-wishes-url="{{ route('tenant.dashboard.birthday-wishes', ['tenant' => tenant('id')]) }}">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="mb-0">Today</h6>
                            @if ($birthdaysToday->count() > 1)
                                <div class="d-flex gap-1">
                                    <button type="button" class="btn btn-white border btn-sm"
                                        data-bs-target="#birthday-today-carousel" data-bs-slide="prev"
                                        aria-label="Previous today's birthdays" title="Previous">
                                        <i class="ti ti-chevron-left"></i>
                                    </button>
                                    <button type="button" class="btn btn-white border btn-sm"
                                        data-bs-target="#birthday-today-carousel" data-bs-slide="next"
                                        aria-label="Next today's birthdays" title="Next">
                                        <i class="ti ti-chevron-right"></i>
                                    </button>
                                </div>
                            @endif
                        </div>
                        @if ($birthdaysToday->isNotEmpty())
                            <div id="birthday-today-carousel" class="carousel slide"
                                data-bs-touch="true" data-bs-pause="hover"
                                @if ($birthdaysToday->count() > 1) data-bs-ride="carousel" data-bs-interval="5000" @endif>
                                <div class="carousel-inner">
                                    @foreach ($birthdaysToday as $birthday)
                                        <div class="carousel-item {{ $loop->first ? 'active' : '' }}">
                                            <div class="p-2 border border-dashed rounded mb-2 birthday-card active d-flex align-items-center gap-2">
                                                <span class="avatar avatar-lg avatar-rounded flex-shrink-0">
                                                    <img src="{{ $birthday['profile_pic_url'] ?: URL::asset('build/img/profiles/avatar-24.jpg') }}"
                                                        alt="{{ $birthday['name'] }}">
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="fw-semibold mb-0 text-truncate">{{ $birthday['name'] }}</p>
                                                    <p class="fs-13 text-white-50 mb-1 text-truncate">{{ $birthday['designation'] }}</p>
                                                    <p class="fs-13 mb-0">
                                                        <i class="ti ti-cake me-1"></i><span data-birthday-wish="today">Happy Birthday! Wishing you a joyful day and a wonderful year ahead.</span>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <p class="text-muted mb-3">No birthdays today</p>
                        @endif
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="mb-0">Tomorrow</h6>
                            @if ($birthdaysTomorrow->count() > 1)
                                <div class="d-flex gap-1">
                                    <button type="button" class="btn btn-white border btn-sm"
                                        data-bs-target="#birthday-tomorrow-carousel" data-bs-slide="prev"
                                        aria-label="Previous tomorrow's birthdays" title="Previous">
                                        <i class="ti ti-chevron-left"></i>
                                    </button>
                                    <button type="button" class="btn btn-white border btn-sm"
                                        data-bs-target="#birthday-tomorrow-carousel" data-bs-slide="next"
                                        aria-label="Next tomorrow's birthdays" title="Next">
                                        <i class="ti ti-chevron-right"></i>
                                    </button>
                                </div>
                            @endif
                        </div>
                        @if ($birthdaysTomorrow->isNotEmpty())
                            <div id="birthday-tomorrow-carousel" class="carousel slide"
                                data-bs-touch="true" data-bs-pause="hover"
                                @if ($birthdaysTomorrow->count() > 1) data-bs-ride="carousel" data-bs-interval="5000" @endif>
                                <div class="carousel-inner">
                                    @foreach ($birthdaysTomorrow as $birthday)
                                        <div class="carousel-item {{ $loop->first ? 'active' : '' }}">
                                            <div class="p-2 border border-dashed rounded mb-2 birthday-card d-flex align-items-center gap-2">
                                                <span class="avatar avatar-lg avatar-rounded flex-shrink-0">
                                                    <img src="{{ $birthday['profile_pic_url'] ?: URL::asset('build/img/profiles/avatar-24.jpg') }}"
                                                        alt="{{ $birthday['name'] }}">
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="fw-semibold mb-0 text-truncate">{{ $birthday['name'] }}</p>
                                                    <p class="fs-13 text-muted mb-1 text-truncate">{{ $birthday['designation'] }}</p>
                                                    <p class="fs-13 mb-0">
                                                        <i class="ti ti-cake me-1"></i><span data-birthday-wish="tomorrow">Early birthday wishes! May the year ahead bring you plenty of happiness.</span>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <p class="text-muted mb-3">No birthdays tomorrow</p>
                        @endif
                        {{-- <p class="text-muted fs-12 mt-3 mb-0">
                            Inspirational quotes provided by
                            <a href="https://zenquotes.io/" target="_blank" rel="noopener noreferrer">ZenQuotes API</a>
                        </p> --}}
                        <p class="text-muted fs-12 mt-3 mb-0 d-none" data-birthday-wishes-status role="status">
                            Birthday wishes could not be refreshed.
                        </p>
                    </div>
                </div>
            </div>
            <!-- /Birthdays -->

            @if ($canViewAnnouncements)
                <!-- Announcements -->
                <div class="col-xxl-4 col-xl-6 d-flex" data-dashboard-static-widget="announcements"
                    data-dashboard-resizable-card="announcements"
                    data-dashboard-widget-label="Announcements" data-dashboard-widget-width="4"
                    data-dashboard-widget-locked="false" data-dashboard-layout-user="{{ $currentUserId }}">
                    <div class="card flex-fill">
                        <div class="card-header pb-2 d-flex align-items-center justify-content-between flex-wrap dashboard-widget-positioned-header dashboard-static-widget-header">
                            <div class="dashboard-widget-position-controls">
                                <button type="button" class="btn btn-white border btn-sm dashboard-widget-drag-handle"
                                    data-dashboard-drag-handle aria-label="Move Announcements section" title="Drag to move">
                                    <i class="ti ti-grip-vertical"></i>
                                </button>
                                <button type="button" class="btn btn-white border btn-sm"
                                    data-dashboard-widget-lock aria-label="Lock Announcements position"
                                    aria-pressed="false" title="Lock position">
                                    <i class="ti ti-lock-open"></i>
                                </button>
                            </div>
                            <h5 class="mb-2">Announcements</h5>
                            <div class="d-flex align-items-center gap-2 mb-2 dashboard-widget-header-controls">
                                <div class="dashboard-widget-width-select-container">
                                    <select class="form-control select2 dashboard-widget-width-select"
                                        data-dashboard-width-select aria-label="Announcements card width">
                                        <option value="12">1/1</option>
                                        <option value="6">1/2</option>
                                        <option value="4" selected>1/3</option>
                                        <option value="auto">Auto</option>
                                        <option value="custom">Custom</option>
                                    </select>
                                    <input type="number" class="form-control dashboard-widget-custom-width-input"
                                        data-dashboard-custom-width-input min="1" max="12" step="1" value="4" required hidden
                                        aria-label="Custom card width in columns" title="Enter 1 to 12 columns">
                                </div>
                                <a href="{{ url('company-structure/announcements') }}" class="btn btn-white border btn-sm">
                                    View all
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            @if ($dashboardAnnouncementGroups->isNotEmpty())
                                <div id="dashboard-announcements-carousel" class="carousel slide"
                                    data-bs-touch="true" data-bs-pause="hover"
                                    @if ($dashboardAnnouncementGroups->flatten(1)->count() > 1) data-bs-ride="carousel" data-bs-interval="5000" @endif>
                                    <div class="carousel-inner">
                                        @foreach ($dashboardAnnouncementGroups as $announcements)
                                            @foreach (collect($announcements)->take(3) as $announcementEntry)
                                                <div class="carousel-item {{ $loop->parent->first && $loop->first ? 'active' : '' }}">
                                                    <div class="d-flex align-items-center justify-content-end gap-2 mb-2">
                                                        @if ($dashboardAnnouncementGroups->flatten(1)->count() > 1)
                                                            <div class="d-flex gap-1 flex-shrink-0">
                                                                <button type="button" class="btn btn-white border btn-sm dashboard-announcement-carousel-control"
                                                                    data-bs-target="#dashboard-announcements-carousel" data-bs-slide="prev"
                                                                    aria-label="Previous announcement" title="Previous">
                                                                    <i class="ti ti-chevron-left"></i>
                                                                </button>
                                                                <button type="button" class="btn btn-white border btn-sm dashboard-announcement-carousel-control"
                                                                    data-bs-target="#dashboard-announcements-carousel" data-bs-slide="next"
                                                                    aria-label="Next announcement" title="Next">
                                                                    <i class="ti ti-chevron-right"></i>
                                                                </button>
                                                            </div>
                                                        @endif
                                                    </div>
                                                    <button type="button"
                                                        class="btn btn-white dashboard-announcement-item d-block w-100 text-start p-2 mb-2 rounded border border-dashed text-reset"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#announcement-detail-modal"
                                                        data-announcement-modal-url="{{ url('company-structure/announcements/'.$announcementEntry['announcement']->id.'/dashboard-modal') }}">
                                                        <div class="d-flex align-items-start justify-content-between gap-2">
                                                            <div class="min-w-0">
                                                                <span class="fw-semibold fs-13 d-block text-truncate">
                                                                    {{ \Illuminate\Support\Str::limit($announcementEntry['announcement']->message, 70) }}
                                                                </span>
                                                                <span class="text-muted fs-12">
                                                                    {{ $announcementEntry['announcement']->from_date?->format('d M h:i A') }} - {{ $announcementEntry['announcement']->to_date?->format('d M h:i A') }}
                                                                </span>
                                                            </div>
                                                            <span class="badge {{ $announcementEntry['statusClass'] }} flex-shrink-0">
                                                                {{ $announcementEntry['status'] }}
                                                            </span>
                                                        </div>
                                                        @if ($announcementEntry['announcement']->attachment)
                                                            <span class="text-primary fs-12"><i class="ti ti-paperclip me-1"></i>Attachment</span>
                                                        @endif
                                                    </button>
                                                </div>
                                            @endforeach
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <div class="text-center py-4">
                                    <i class="ti ti-speakerphone fs-32 text-muted"></i>
                                    <p class="text-muted mb-0 mt-2">No announcements for your departments.</p>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                <!-- /Announcements -->
            @endif

        </div>

    </div>
    <!-- End Content -->

    @include('partials.footer')

</div>
<!-- ========================
        End Page Content
    ========================= -->

<div class="modal fade" id="employee-status-employees-modal" tabindex="-1"
    aria-labelledby="employee-status-employees-title" aria-hidden="true"
    data-employee-status-employees-modal>
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="employee-status-employees-title" data-employee-status-employees-title>
                    Employees
                </h5>
                <button type="button" class="btn btn-light border btn-sm employee-status-modal-close"
                    data-bs-dismiss="modal" aria-label="Close">
                    <i class="ti ti-x" aria-hidden="true"></i>
                    <span class="visually-hidden">Close</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-0 d-none" role="status" aria-live="polite"
                    data-employee-status-employees-message>
                </p>
                <div class="gridjs-head" data-employee-status-page-size>
                    <div class="gridjs-length">
                        <label class="d-flex align-items-center gap-2 mb-0">
                            <span>Row Per Page</span>
                            <select class="gridjs-select gridjs-page-limit-select" data-employee-status-per-page
                                aria-label="Records per page">
                                <option value="10" selected>10</option>
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </label>
                    </div>
                    <div class="gridjs-search">
                        <input type="search" class="gridjs-input gridjs-search-input"
                            placeholder="Search" aria-label="Search employees" data-employee-status-search>
                    </div>
                </div>
                <div class="table-responsive d-none" data-employee-status-employees-table>
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Employee</th>
                                <th scope="col">Designation</th>
                                <th scope="col">Date(s)</th>
                            </tr>
                        </thead>
                        <tbody data-employee-status-employees-list></tbody>
                    </table>
                </div>
            </div>
            <div class="gridjs-footer" data-employee-status-pagination>
                <div class="gridjs-pagination">
                    <div class="gridjs-summary" data-employee-status-pagination-summary></div>
                    <div class="gridjs-pages" aria-label="Employee list pagination"
                        data-employee-status-pagination-links></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="announcement-detail-modal" tabindex="-1"
    aria-labelledby="announcement-detail-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="announcement-detail-modal-title">Announcement Details</h5>
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal"
                    aria-label="Close announcement details">
                    <i class="ti ti-x" aria-hidden="true"></i>
                </button>
            </div>
            <div class="modal-body" data-announcement-modal-content aria-live="polite">
                <div class="text-center py-4">
                    <span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span>
                    <span class="visually-hidden">Loading announcement details</span>
                </div>
            </div>
        </div>
    </div>
</div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var attendanceClock = document.querySelector('[data-attendance-clock]');
                if (attendanceClock) {
                    var serverTime = Number(attendanceClock.dataset.timestamp) * 1000;
                    var clockStartedAt = Date.now();
                    var attendanceTimeFormatter = new Intl.DateTimeFormat('en-GB', {
                        timeZone: attendanceClock.dataset.timezone,
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit',
                        hour12: true,
                        day: '2-digit',
                        month: 'short',
                        year: 'numeric'
                    });
                    var updateAttendanceClock = function () {
                        var parts = attendanceTimeFormatter.formatToParts(
                            new Date(serverTime + Date.now() - clockStartedAt)
                        );
                        var formattedParts = {};
                        parts.forEach(function (part) {
                            formattedParts[part.type] = part.value;
                        });
                        attendanceClock.textContent = formattedParts.hour + ':'
                            + formattedParts.minute + ':' + formattedParts.second + ' '
                            + formattedParts.dayPeriod.toUpperCase() + ', '
                            + formattedParts.day + ' ' + formattedParts.month + ' '
                            + formattedParts.year;
                    };
                    updateAttendanceClock();
                    window.setInterval(updateAttendanceClock, 1000);
                }

                document.querySelectorAll('[data-dashboard-resizable-card]').forEach(function (widget) {
                    if (widget.closest('#dashboard-widget-grid-tertiary')) {
                        return;
                    }

                    var widthSelect = widget.querySelector('[data-dashboard-width-select]');
                    var customWidthInput = widget.querySelector('[data-dashboard-custom-width-input]');
                    var widthSelectContainer = widget.querySelector('.dashboard-widget-width-select-container');
                    var storageKey = 'dashboard-' + widget.dataset.dashboardResizableCard + '-width:'
                        + widget.dataset.dashboardLayoutUser;

                    var applyCardWidth = function (selection, customColumns, save) {
                        var isCustomWidth = selection === 'custom';
                        var width = isCustomWidth ? String(customColumns || '3') : String(selection);
                        var numericWidth = Number(width);
                        if (
                            (isCustomWidth && (!/^\d+$/.test(width) || numericWidth < 1 || numericWidth > 12))
                            || (!isCustomWidth && ['4', '6', '12', 'auto'].indexOf(width) === -1)
                        ) {
                            isCustomWidth = true;
                            width = '3';
                        }

                        widget.dataset.dashboardWidgetWidth = width;
                        widget.dataset.dashboardWidgetWidthMode = isCustomWidth ? 'custom' : 'preset';
                        if (width === 'auto') {
                            widget.style.setProperty('flex', 'none');
                            widget.style.setProperty('width', '100%');
                            widget.style.setProperty('max-width', '100%');
                            widget.style.setProperty('grid-column', '1 / -1');
                        } else {
                            widget.style.setProperty('flex', 'none');
                            widget.style.setProperty('width', '100%');
                            widget.style.setProperty('max-width', '100%');
                            widget.style.setProperty('grid-column', 'span ' + numericWidth);
                        }
                        Array.prototype.slice.call(widget.classList).forEach(function (className) {
                            if (/^col-(?:xxl|xl)(?:-\d+)?$/.test(className)) {
                                widget.classList.remove(className);
                            }
                        });
                        var widthSuffix = width === 'auto' ? '' : '-' + width;
                        widget.classList.add('col-xxl' + widthSuffix, 'col-xl' + widthSuffix);

                        widthSelect.value = isCustomWidth ? 'custom' : width;
                        if (widthSelect.tomselect) {
                            widthSelect.tomselect.setValue(widthSelect.value, true);
                        }
                        customWidthInput.value = isCustomWidth ? width : customWidthInput.value;
                        customWidthInput.hidden = !isCustomWidth;
                        customWidthInput.style.display = isCustomWidth ? 'block' : 'none';
                        widthSelectContainer.classList.toggle('is-custom-width', isCustomWidth);
                        widthSelectContainer.style.display = isCustomWidth ? 'grid' : 'flex';
                        widthSelectContainer.style.width = isCustomWidth ? '184px' : '82px';
                        widthSelectContainer.style.flexBasis = isCustomWidth ? '184px' : '82px';
                        widthSelectContainer.style.gridTemplateColumns = isCustomWidth ? '96px 80px' : '';

                        var selectWrapper = widthSelectContainer.querySelector('.ts-wrapper');
                        if (selectWrapper) {
                            var selectWidth = isCustomWidth ? '96px' : '82px';
                            selectWrapper.style.setProperty('width', selectWidth, 'important');
                            selectWrapper.style.setProperty('min-width', isCustomWidth ? '0' : selectWidth);
                            selectWrapper.style.setProperty('max-width', selectWidth);
                        }

                        if (save) {
                            localStorage.setItem(storageKey, isCustomWidth ? 'custom:' + width : width);
                        }
                    };

                    var savedWidth = localStorage.getItem(storageKey);
                    if (savedWidth && savedWidth.indexOf('custom:') === 0) {
                        applyCardWidth('custom', savedWidth.substring(7), false);
                    } else {
                        applyCardWidth(
                            savedWidth || widget.dataset.dashboardWidgetWidth,
                            '',
                            false
                        );
                    }

                    var handleWidthSelectChange = function () {
                        var selection = widthSelect.value;
                        if (selection === 'custom' && widget.dataset.dashboardWidgetWidthMode !== 'custom') {
                            customWidthInput.value = widget.dataset.dashboardWidgetWidth === 'auto'
                                ? '3'
                                : widget.dataset.dashboardWidgetWidth;
                        }
                        if (selection === 'custom' && !customWidthInput.checkValidity()) {
                            customWidthInput.reportValidity();
                            return;
                        }
                        applyCardWidth(
                            selection,
                            selection === 'custom' ? customWidthInput.value : '',
                            true
                        );
                    };
                    if (widthSelect.tomselect && typeof widthSelect.tomselect.on === 'function') {
                        widthSelect.tomselect.on('change', handleWidthSelectChange);
                    } else {
                        widthSelect.addEventListener('change', handleWidthSelectChange);
                    }

                    var handleCustomWidthChange = function () {
                        if (!customWidthInput.checkValidity()) {
                            return;
                        }
                        applyCardWidth('custom', customWidthInput.value, true);
                    };
                    customWidthInput.addEventListener('input', handleCustomWidthChange);
                    customWidthInput.addEventListener('change', function () {
                        if (!customWidthInput.checkValidity()) {
                            customWidthInput.reportValidity();
                            return;
                        }
                        handleCustomWidthChange();
                    });
                });

                document.querySelectorAll('[data-dashboard-static-widget="clock-in-out"]').forEach(function (widget) {
                    const statusTrack = widget.querySelector('[data-clock-in-out-status-track]');
                    const statusSlides = Array.from(widget.querySelectorAll('[data-clock-in-out-status-slide]'));
                    const statusPosition = widget.querySelector('[data-clock-in-out-status-position]');
                    let activeStatusSlide = 0;
                    let statusSlideTimer = null;

                    function showStatusSlide(index) {
                        activeStatusSlide = (index + statusSlides.length) % statusSlides.length;
                        statusTrack.style.transform = 'translateX(-' + (activeStatusSlide * 100) + '%)';
                        statusSlides.forEach(function (slide, slideIndex) {
                            slide.setAttribute('aria-hidden', String(slideIndex !== activeStatusSlide));
                        });
                        if (statusPosition) {
                            statusPosition.textContent = (activeStatusSlide + 1) + ' / ' + statusSlides.length;
                        }
                    }

                    function startStatusSlideTimer() {
                        if (statusSlides.length > 1 && !statusSlideTimer) {
                            statusSlideTimer = window.setInterval(function () {
                                showStatusSlide(activeStatusSlide + 1);
                            }, 4000);
                        }
                    }

                    widget.addEventListener('click', function (event) {
                        const toggle = event.target.closest('[data-clock-in-out-employee-toggle]');
                        if (toggle && widget.contains(toggle)) {
                            const details = document.getElementById(toggle.getAttribute('aria-controls'));
                            if (details) {
                                const isExpanded = !details.hidden;
                                details.hidden = isExpanded;
                                widget.querySelectorAll('[data-clock-in-out-employee-toggle]').forEach(function (employeeToggle) {
                                    if (employeeToggle.getAttribute('aria-controls') === toggle.getAttribute('aria-controls')) {
                                        employeeToggle.setAttribute('aria-expanded', String(!isExpanded));
                                    }
                                });
                            }
                        }

                        const statusControl = event.target.closest(
                            '[data-clock-in-out-status-prev], [data-clock-in-out-status-next]'
                        );
                        if (!statusControl || !widget.contains(statusControl)) {
                            return;
                        }

                        const direction = statusControl.hasAttribute('data-clock-in-out-status-next') ? 1 : -1;
                        showStatusSlide(activeStatusSlide + direction);
                    });
                    if (statusSlides.length > 0) {
                        showStatusSlide(0);
                        startStatusSlideTimer();
                    }
                });

                const periodSelect = document.querySelector('[data-employee-status-period]');
                const statusCard = periodSelect && periodSelect.closest('[data-employee-status-card]');
                if (!periodSelect || !statusCard) {
                    return;
                }

                const groupingSelect = statusCard.querySelector('[data-employee-status-grouping]');
                const masterSelect = statusCard.querySelector('[data-employee-status-master]');
                const groupingDataElement = document.getElementById('employee-grouping-data');
                const employeeGroupings = groupingDataElement
                    ? JSON.parse(groupingDataElement.textContent)
                    : {};
                const feedback = statusCard.querySelector('[data-employee-status-feedback]');
                const performerList = statusCard.querySelector('[data-employee-status-performer-list]');
                const emptyPerformers = statusCard.querySelector('[data-employee-status-empty]');
                const carouselControls = statusCard.querySelector('[data-employee-status-carousel-controls]');
                const statusKeys = ['present', 'partial_absent', 'complete_absent', 'leave'];
                const detailButtons = statusCard.querySelectorAll('[data-employee-status-detail]');
                const detailsModal = document.querySelector('[data-employee-status-employees-modal]');
                const detailsTitle = detailsModal && detailsModal.querySelector('[data-employee-status-employees-title]');
                const detailsMessage = detailsModal && detailsModal.querySelector('[data-employee-status-employees-message]');
                const detailsTable = detailsModal && detailsModal.querySelector('[data-employee-status-employees-table]');
                const detailsList = detailsModal && detailsModal.querySelector('[data-employee-status-employees-list]');
                const detailsPerPage = detailsModal && detailsModal.querySelector('[data-employee-status-per-page]');
                const detailsSearch = detailsModal && detailsModal.querySelector('[data-employee-status-search]');
                const detailsPaginationSummary = detailsModal
                    && detailsModal.querySelector('[data-employee-status-pagination-summary]');
                const detailsPaginationLinks = detailsModal
                    && detailsModal.querySelector('[data-employee-status-pagination-links]');
                const detailsPagination = detailsModal
                    && detailsModal.querySelector('[data-employee-status-pagination]');
                const statusLabels = {
                    present: 'Present',
                    partial_absent: 'Partial Absent',
                    complete_absent: 'Complete Absent',
                    leave: 'Leave',
                };
                const numberFormatter = new Intl.NumberFormat();
                let confirmedPeriod = periodSelect.value;
                let confirmedGrouping = groupingSelect ? groupingSelect.value : 'department';
                let confirmedMasterId = masterSelect && masterSelect.value ? masterSelect.value : null;
                let detailsRequestId = 0;
                let activeDetailsStatus = null;
                let searchTimeout = null;

                function setSelectValue(select, value) {
                    if (select.tomselect) {
                        select.tomselect.setValue(value, true);
                    } else {
                        select.value = value;
                    }
                }

                function populateMasterOptions(groupingKey, selectedValue) {
                    if (!masterSelect) {
                        return;
                    }

                    const grouping = employeeGroupings[groupingKey];
                    if (!grouping) {
                        return;
                    }

                    const pluralLabel = /y$/i.test(grouping.label)
                        ? grouping.label.slice(0, -1) + 'ies'
                        : grouping.label + 's';
                    const options = [{
                        value: '',
                        text: 'All ' + pluralLabel,
                    }];
                    grouping.categories.forEach(function (category, index) {
                        options.push({
                            value: String(grouping.categoryIds[index]),
                            text: category,
                        });
                    });

                    if (masterSelect.tomselect) {
                        masterSelect.tomselect.clear(true);
                        masterSelect.tomselect.clearOptions();
                        masterSelect.tomselect.addOptions(options);
                        masterSelect.tomselect.setValue(selectedValue || '', true);
                        masterSelect.tomselect.refreshOptions(false);
                    } else {
                        masterSelect.replaceChildren();
                        options.forEach(function (option) {
                            masterSelect.add(new Option(option.text, option.value));
                        });
                        masterSelect.value = selectedValue || '';
                    }
                }

                if (groupingSelect && masterSelect) {
                    populateMasterOptions(groupingSelect.value, confirmedMasterId);
                }

                function renderPagination(pagination) {
                    if (!detailsPaginationSummary || !detailsPaginationLinks) {
                        return;
                    }

                    const firstItem = pagination.total === 0
                        ? 0
                        : (pagination.current_page - 1) * pagination.per_page + 1;
                    const lastItem = Math.min(pagination.current_page * pagination.per_page, pagination.total);
                    detailsPaginationSummary.textContent = pagination.total === 0
                        ? 'No records to show'
                        : 'Showing ' + firstItem + '-' + lastItem + ' of ' + pagination.total + ' entries';
                    detailsPaginationLinks.replaceChildren();

                    function addPage(label, page, className, ariaLabel, title) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.textContent = label;
                        if (className) {
                            button.className = className;
                        }
                        if (ariaLabel) {
                            button.setAttribute('aria-label', ariaLabel);
                        }
                        if (title) {
                            button.title = title;
                        }
                        if (className === 'gridjs-currentPage') {
                            button.setAttribute('aria-current', 'page');
                        }
                        if (page !== null) {
                            button.dataset.employeeStatusPage = String(page);
                        } else if (title === 'Previous' || title === 'Next') {
                            button.disabled = true;
                        }
                        detailsPaginationLinks.appendChild(button);
                    }

                    function addPageNumber(page) {
                        addPage(
                            String(page),
                            page === pagination.current_page ? null : page,
                            page === pagination.current_page ? 'gridjs-currentPage' : '',
                            'Page ' + page,
                        );
                    }

                    function addSpread() {
                        const spread = document.createElement('button');
                        spread.type = 'button';
                        spread.className = 'gridjs-spread';
                        spread.textContent = '...';
                        spread.disabled = true;
                        spread.setAttribute('aria-hidden', 'true');
                        detailsPaginationLinks.appendChild(spread);
                    }

                    addPage(
                        '',
                        pagination.current_page > 1 ? pagination.current_page - 1 : null,
                        '',
                        'Previous page',
                        'Previous',
                    );
                    if (pagination.last_page <= 7) {
                        for (let page = 1; page <= pagination.last_page; page++) {
                            addPageNumber(page);
                        }
                    } else if (pagination.current_page < 4) {
                        for (let page = 1; page <= 4; page++) {
                            addPageNumber(page);
                        }
                        addSpread();
                        addPageNumber(pagination.last_page);
                    } else if (pagination.current_page > pagination.last_page - 3) {
                        addPageNumber(1);
                        addSpread();
                        for (let page = pagination.last_page - 3; page <= pagination.last_page; page++) {
                            addPageNumber(page);
                        }
                    } else {
                        addPageNumber(1);
                        addSpread();
                        for (let page = pagination.current_page - 1; page <= pagination.current_page + 1; page++) {
                            addPageNumber(page);
                        }
                        addSpread();
                        addPageNumber(pagination.last_page);
                    }
                    addPage(
                        '',
                        pagination.current_page < pagination.last_page ? pagination.current_page + 1 : null,
                        '',
                        'Next page',
                        'Next',
                    );
                }

                function loadEmployeeDetails(status, page, perPage) {
                    window.clearTimeout(searchTimeout);
                    if (
                        !detailsModal
                        || !detailsTitle
                        || !detailsMessage
                        || !detailsTable
                        || !detailsList
                        || !window.bootstrap
                        || !window.bootstrap.Modal
                    ) {
                        return;
                    }

                    const selectedPeriod = periodSelect.value;
                    const selectedSearch = detailsSearch ? detailsSearch.value.trim() : '';
                    const requestId = ++detailsRequestId;
                    const preserveResults = activeDetailsStatus === status
                        && detailsTable
                        && !detailsTable.classList.contains('d-none');
                    activeDetailsStatus = status;
                    detailsTitle.textContent = statusLabels[status] + ' Employees';
                    detailsMessage.textContent = '';
                    detailsMessage.classList.add('d-none');
                    detailsMessage.classList.remove('text-danger');
                    if (!preserveResults) {
                        detailsTable.classList.add('d-none');
                        detailsList.replaceChildren();
                        if (detailsPagination) {
                            detailsPagination.classList.add('d-none');
                        }
                    }
                    window.bootstrap.Modal.getOrCreateInstance(detailsModal).show();

                    fetch(periodSelect.dataset.employeeStatusDetailsUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': periodSelect.dataset.csrfToken,
                        },
                        body: JSON.stringify({
                            employee_status_period: selectedPeriod,
                            employee_status_grouping: groupingSelect ? groupingSelect.value : 'department',
                            employee_status_master_id: masterSelect && masterSelect.value
                                ? Number(masterSelect.value)
                                : null,
                            status: status,
                            page: page,
                            per_page: perPage,
                            search: selectedSearch,
                        }),
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Employee list request failed.');
                            }

                            return response.json();
                        })
                        .then(function (data) {
                            if (requestId !== detailsRequestId) {
                                return;
                            }

                            if (
                                !data
                                || data.employeeStatusPeriod !== selectedPeriod
                                || data.employeeStatusGrouping !== (groupingSelect ? groupingSelect.value : 'department')
                                || data.employeeStatusMasterId !== (
                                    masterSelect && masterSelect.value ? Number(masterSelect.value) : null
                                )
                                || data.status !== status
                                || data.search !== selectedSearch
                                || !Array.isArray(data.employees)
                                || !data.pagination
                                || !Number.isInteger(data.pagination.current_page)
                                || !Number.isInteger(data.pagination.last_page)
                                || !Number.isInteger(data.pagination.per_page)
                                || !Number.isInteger(data.pagination.total)
                                || data.employees.some(function (employee) {
                                    return !employee
                                        || !Number.isFinite(employee.id)
                                        || typeof employee.name !== 'string'
                                        || typeof employee.designation !== 'string'
                                        || !Array.isArray(employee.dates)
                                        || employee.dates.some(function (date) {
                                            return typeof date !== 'string';
                                        });
                                })
                            ) {
                                throw new Error('Employee list response is invalid.');
                            }

                            detailsList.replaceChildren();
                            if (data.employees.length === 0) {
                                detailsTable.classList.add('d-none');
                                detailsMessage.classList.remove('d-none');
                                detailsMessage.textContent = 'No employees found for this status and period.';
                            } else {
                                data.employees.forEach(function (employee) {
                                    const row = document.createElement('tr');
                                    const name = document.createElement('td');
                                    const designation = document.createElement('td');
                                    const dates = document.createElement('td');
                                    name.textContent = employee.name;
                                    designation.textContent = employee.designation;
                                    dates.textContent = employee.dates.join(', ');
                                    row.append(name, designation, dates);
                                    detailsList.appendChild(row);
                                });

                                detailsMessage.classList.add('d-none');
                                detailsTable.classList.remove('d-none');
                            }

                            if (detailsPerPage) {
                                detailsPerPage.value = String(data.pagination.per_page);
                            }
                            renderPagination(data.pagination);
                            if (detailsPagination) {
                                detailsPagination.classList.remove('d-none');
                            }
                        })
                        .catch(function () {
                            if (requestId !== detailsRequestId) {
                                return;
                            }

                            detailsMessage.classList.remove('d-none');
                            detailsMessage.classList.add('text-danger');
                            detailsMessage.textContent = 'Unable to load employees. Please try again.';
                        });
                }

                detailButtons.forEach(function (button) {
                    button.addEventListener('click', function () {
                        const status = button.dataset.employeeStatusDetail;
                        if (detailsSearch) {
                            detailsSearch.value = '';
                        }
                        loadEmployeeDetails(status, 1, detailsPerPage ? Number(detailsPerPage.value) : 10);
                    });
                });

                if (detailsPerPage) {
                    detailsPerPage.addEventListener('change', function () {
                        if (activeDetailsStatus) {
                            loadEmployeeDetails(activeDetailsStatus, 1, Number(detailsPerPage.value));
                        }
                    });
                }

                if (detailsPaginationLinks) {
                    detailsPaginationLinks.addEventListener('click', function (event) {
                        const pageButton = event.target.closest('[data-employee-status-page]');
                        if (pageButton && activeDetailsStatus) {
                            loadEmployeeDetails(
                                activeDetailsStatus,
                                Number(pageButton.dataset.employeeStatusPage),
                                detailsPerPage ? Number(detailsPerPage.value) : 10,
                            );
                        }
                    });
                }

                if (detailsSearch) {
                    detailsSearch.addEventListener('input', function () {
                        window.clearTimeout(searchTimeout);
                        searchTimeout = window.setTimeout(function () {
                            if (activeDetailsStatus) {
                                loadEmployeeDetails(
                                    activeDetailsStatus,
                                    1,
                                    detailsPerPage ? Number(detailsPerPage.value) : 10,
                                );
                            }
                        }, 300);
                    });
                }

                function renderPerformers(performers) {
                    performerList.replaceChildren();

                    performers.forEach(function (performer, index) {
                        const item = document.createElement('div');
                        item.className = 'carousel-item' + (index === 0 ? ' active' : '');

                        const card = document.createElement('div');
                        card.className = 'p-2 d-flex align-items-center justify-content-between border border-primary bg-primary-100 br-5 perfomer-card';

                        const identity = document.createElement('div');
                        identity.className = 'd-flex align-items-center overflow-hidden';
                        const award = document.createElement('span');
                        award.className = 'me-2 flex-shrink-0';
                        const awardIcon = document.createElement('i');
                        awardIcon.className = 'ti ti-award-filled text-primary fs-24';
                        award.appendChild(awardIcon);

                        const avatar = document.createElement('span');
                        avatar.className = 'avatar avatar-md me-2 flex-shrink-0';
                        if (performer.profile_pic_url) {
                            const image = document.createElement('img');
                            image.src = performer.profile_pic_url;
                            image.className = 'rounded-circle border border-white';
                            image.alt = '';
                            avatar.appendChild(image);
                        } else {
                            const initials = document.createElement('span');
                            initials.className = 'avatar-title rounded-circle bg-light text-dark';
                            initials.textContent = performer.name.slice(0, 1).toUpperCase();
                            avatar.appendChild(initials);
                        }

                        const details = document.createElement('div');
                        details.className = 'overflow-hidden';
                        const name = document.createElement('h6');
                        name.className = 'text-truncate mb-1 fs-14 fw-medium';
                        name.textContent = performer.name;
                        const designation = document.createElement('p');
                        designation.className = 'fs-13 mb-0 text-truncate';
                        designation.textContent = performer.designation;
                        details.append(name, designation);
                        identity.append(award, avatar, details);

                        const performance = document.createElement('div');
                        performance.className = 'text-end ms-2 flex-shrink-0';
                        const performanceLabel = document.createElement('p');
                        performanceLabel.className = 'fs-13 mb-1';
                        performanceLabel.textContent = 'Performance';
                        const performanceValue = document.createElement('h5');
                        performanceValue.className = 'text-primary mb-0';
                        performanceValue.textContent = performer.performance + '%';
                        performance.append(performanceLabel, performanceValue);

                        card.append(identity, performance);
                        item.appendChild(card);
                        performerList.appendChild(item);
                    });

                    emptyPerformers.classList.toggle('d-none', performers.length > 0);
                    carouselControls.classList.toggle('d-none', performers.length <= 1);
                }

                function updateEmployeeStatus() {
                    const selectedPeriod = periodSelect.value;
                    const selectedGrouping = groupingSelect ? groupingSelect.value : 'department';
                    const selectedMasterId = masterSelect && masterSelect.value
                        ? Number(masterSelect.value)
                        : null;
                    statusCard.setAttribute('aria-busy', 'true');
                    periodSelect.disabled = true;
                    if (groupingSelect) {
                        groupingSelect.disabled = true;
                    }
                    if (masterSelect) {
                        masterSelect.disabled = true;
                    }
                    feedback.classList.add('d-none');
                    feedback.textContent = '';

                    fetch(periodSelect.dataset.employeeStatusUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': periodSelect.dataset.csrfToken,
                        },
                        body: JSON.stringify({
                            employee_status_period: selectedPeriod,
                            employee_status_grouping: selectedGrouping,
                            employee_status_master_id: selectedMasterId,
                        }),
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Employee Status request failed.');
                            }

                            return response.json();
                        })
                        .then(function (data) {
                            if (
                                !data
                                || !Number.isFinite(data.totalEmployees)
                                || data.employeeStatusPeriod !== selectedPeriod
                                || data.employeeStatusGrouping !== selectedGrouping
                                || data.employeeStatusMasterId !== selectedMasterId
                                || !data.employeeStatusCounts
                                || !data.employeeStatusPercentages
                                || !Array.isArray(data.topPerformers)
                                || statusKeys.some(function (key) {
                                    return !Number.isFinite(data.employeeStatusCounts[key])
                                        || !Number.isFinite(data.employeeStatusPercentages[key])
                                        || data.employeeStatusPercentages[key] < 0
                                        || data.employeeStatusPercentages[key] > 100;
                                })
                                || data.topPerformers.some(function (performer) {
                                    return !performer
                                        || typeof performer.name !== 'string'
                                        || typeof performer.designation !== 'string'
                                        || !Number.isFinite(performer.performance)
                                        || (
                                            performer.profile_pic_url !== null
                                            && typeof performer.profile_pic_url !== 'string'
                                        );
                                })
                            ) {
                                throw new Error('Employee Status response is invalid.');
                            }

                            statusCard.querySelector('[data-employee-status-total]').textContent =
                                numberFormatter.format(data.totalEmployees);

                            statusKeys.forEach(function (key) {
                                const count = data.employeeStatusCounts[key];
                                const percentage = data.employeeStatusPercentages[key];
                                statusCard.querySelector('[data-employee-status-count="' + key + '"]').textContent =
                                    numberFormatter.format(count);
                                statusCard.querySelector('[data-employee-status-percent="' + key + '"]').textContent =
                                    '(' + Math.round(percentage) + '%)';

                                const progress = statusCard.querySelector('[data-employee-status-progress="' + key + '"]');
                                progress.style.width = percentage.toFixed(2) + '%';
                                progress.setAttribute('aria-valuenow', String(Math.round(percentage)));
                            });

                            renderPerformers(data.topPerformers);
                            confirmedPeriod = data.employeeStatusPeriod;
                            confirmedGrouping = data.employeeStatusGrouping;
                            confirmedMasterId = data.employeeStatusMasterId === null
                                ? null
                                : String(data.employeeStatusMasterId);
                            feedback.classList.add('d-none');
                            feedback.textContent = '';
                        })
                        .catch(function () {
                            setSelectValue(periodSelect, confirmedPeriod);
                            if (groupingSelect) {
                                setSelectValue(groupingSelect, confirmedGrouping);
                            }
                            if (masterSelect && groupingSelect) {
                                populateMasterOptions(confirmedGrouping, confirmedMasterId);
                            }

                            feedback.classList.remove('d-none', 'text-muted');
                            feedback.classList.add('text-danger');
                            feedback.textContent = 'Unable to update Employee Status. Please try again.';
                        })
                        .finally(function () {
                            periodSelect.disabled = false;
                            if (groupingSelect) {
                                groupingSelect.disabled = false;
                            }
                            if (masterSelect) {
                                masterSelect.disabled = false;
                            }
                            statusCard.setAttribute('aria-busy', 'false');
                        });
                }

                periodSelect.addEventListener('change', updateEmployeeStatus);
                if (groupingSelect) {
                    groupingSelect.addEventListener('change', function () {
                        populateMasterOptions(groupingSelect.value, null);
                        updateEmployeeStatus();
                    });
                }
                if (masterSelect) {
                    masterSelect.addEventListener('change', updateEmployeeStatus);
                }
            });

            document.addEventListener('DOMContentLoaded', function () {
                const periodSelect = document.querySelector('[data-leave-details-period]');
                const card = periodSelect && periodSelect.closest('[data-leave-details-card]');
                if (!periodSelect || !card) {
                    return;
                }

                const feedback = card.querySelector('[data-leave-details-feedback]');
                const totalLeaves = card.querySelector('[data-leave-details-total]');
                const pendingRequests = card.querySelector('[data-leave-details-requests]');
                const leaveCountFormatter = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
                const requestCountFormatter = new Intl.NumberFormat();
                let confirmedPeriod = periodSelect.value;

                periodSelect.addEventListener('change', function () {
                    const selectedPeriod = periodSelect.value;
                    card.setAttribute('aria-busy', 'true');
                    periodSelect.disabled = true;
                    feedback.classList.add('d-none');
                    feedback.textContent = '';

                    fetch(periodSelect.dataset.leaveDetailsUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': periodSelect.dataset.csrfToken,
                        },
                        body: JSON.stringify({ leave_details_period: selectedPeriod }),
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Leave Details request failed.');
                            }

                            return response.json();
                        })
                        .then(function (data) {
                            if (
                                !data
                                || data.leaveDetailsPeriod !== selectedPeriod
                                || !Number.isFinite(data.totalLeaves)
                                || data.totalLeaves < 0
                                || !Number.isInteger(data.pendingLeaveRequests)
                                || data.pendingLeaveRequests < 0
                            ) {
                                throw new Error('Leave Details response is invalid.');
                            }

                            totalLeaves.textContent = leaveCountFormatter.format(data.totalLeaves);
                            pendingRequests.textContent = requestCountFormatter.format(data.pendingLeaveRequests);
                            confirmedPeriod = data.leaveDetailsPeriod;
                            feedback.classList.add('d-none');
                            feedback.textContent = '';
                        })
                        .catch(function () {
                            if (periodSelect.tomselect) {
                                periodSelect.tomselect.setValue(confirmedPeriod, true);
                            } else {
                                periodSelect.value = confirmedPeriod;
                            }

                            feedback.classList.remove('d-none');
                            feedback.textContent = 'Unable to update Leave Details. Please try again.';
                        })
                        .finally(function () {
                            periodSelect.disabled = false;
                            card.setAttribute('aria-busy', 'false');
                        });
                });
            });

            document.addEventListener('DOMContentLoaded', function () {
                const periodSelect = document.querySelector('[data-late-coming-trend-period]');
                const card = periodSelect && periodSelect.closest('[data-late-coming-trend-card]');
                if (!periodSelect || !card) {
                    return;
                }

                const chartElement = card.querySelector('[data-late-coming-trend-chart]');
                const feedback = card.querySelector('[data-late-coming-trend-feedback]');
                const totalElement = card.querySelector('[data-late-coming-trend-total]');
                const numberFormatter = new Intl.NumberFormat();
                let confirmedPeriod = periodSelect.value;
                let chart = null;

                function parseChartData(element) {
                    try {
                        return {
                            labels: JSON.parse(element.dataset.lateComingTrendLabels || '[]'),
                            series: JSON.parse(element.dataset.lateComingTrendSeries || '[]'),
                        };
                    } catch (error) {
                        return { labels: [], series: [] };
                    }
                }

                function renderChart(labels, series) {
                    if (typeof window.ApexCharts !== 'function') {
                        feedback.classList.remove('d-none');
                        feedback.textContent = 'Late Coming Trend chart could not be loaded.';
                        return;
                    }

                    const options = {
                        chart: {
                            type: 'line',
                            height: 220,
                            toolbar: { show: false },
                            zoom: { enabled: false },
                        },
                        colors: ['#0C4B5E'],
                        series: [{ name: 'Late employees', data: series }],
                        labels: labels,
                        xaxis: {
                            categories: labels,
                            tickAmount: Math.min(labels.length, 10),
                            labels: { rotate: -35, style: { fontSize: '11px' } },
                        },
                        yaxis: {
                            min: 0,
                            forceNiceScale: true,
                            labels: { formatter: function (value) { return Math.round(value); } },
                        },
                        stroke: { curve: 'smooth', width: 3 },
                        markers: { size: 4, colors: ['#0C4B5E'], strokeWidth: 2 },
                        grid: { borderColor: '#EEF0F5', strokeDashArray: 4 },
                        dataLabels: { enabled: false },
                        tooltip: { y: { formatter: function (value) { return numberFormatter.format(value) + ' late'; } } },
                    };

                    if (chart) {
                        chart.updateOptions(options);
                        chart.updateSeries(options.series);
                    } else {
                        chart = new window.ApexCharts(chartElement, options);
                        chart.render();
                    }
                }

                const initialData = parseChartData(chartElement);
                renderChart(initialData.labels, initialData.series);

                periodSelect.addEventListener('change', function () {
                    const selectedPeriod = periodSelect.value;
                    card.setAttribute('aria-busy', 'true');
                    periodSelect.disabled = true;
                    feedback.classList.add('d-none');
                    feedback.textContent = '';

                    fetch(periodSelect.dataset.lateComingTrendUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': periodSelect.dataset.csrfToken,
                        },
                        body: JSON.stringify({ late_coming_trend_period: selectedPeriod }),
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Late Coming Trend request failed.');
                            }
                            return response.json();
                        })
                        .then(function (data) {
                            if (
                                !data
                                || data.lateComingTrendPeriod !== selectedPeriod
                                || !Array.isArray(data.lateComingTrendLabels)
                                || !Array.isArray(data.lateComingTrendSeries)
                                || data.lateComingTrendLabels.length !== data.lateComingTrendSeries.length
                                || !Number.isFinite(data.lateComingTrendTotal)
                                || data.lateComingTrendTotal < 0
                            ) {
                                throw new Error('Late Coming Trend response is invalid.');
                            }

                            chartElement.dataset.lateComingTrendLabels = JSON.stringify(data.lateComingTrendLabels);
                            chartElement.dataset.lateComingTrendSeries = JSON.stringify(data.lateComingTrendSeries);
                            totalElement.textContent = numberFormatter.format(data.lateComingTrendTotal);
                            renderChart(data.lateComingTrendLabels, data.lateComingTrendSeries);
                            confirmedPeriod = data.lateComingTrendPeriod;
                        })
                        .catch(function () {
                            if (periodSelect.tomselect) {
                                periodSelect.tomselect.setValue(confirmedPeriod, true);
                            } else {
                                periodSelect.value = confirmedPeriod;
                            }
                            feedback.classList.remove('d-none');
                            feedback.textContent = 'Unable to update Late Coming Trend. Please try again.';
                        })
                        .finally(function () {
                            periodSelect.disabled = false;
                            card.setAttribute('aria-busy', 'false');
                        });
                });
            });

            document.addEventListener('DOMContentLoaded', function () {
                const periodSelect = document.querySelector('[data-early-going-trend-period]');
                const card = periodSelect && periodSelect.closest('[data-early-going-trend-card]');
                if (!periodSelect || !card) {
                    return;
                }

                const chartElement = card.querySelector('[data-early-going-trend-chart]');
                const feedback = card.querySelector('[data-early-going-trend-feedback]');
                const totalElement = card.querySelector('[data-early-going-trend-total]');
                const numberFormatter = new Intl.NumberFormat();
                let confirmedPeriod = periodSelect.value;
                let chart = null;

                function parseChartData() {
                    try {
                        return {
                            labels: JSON.parse(chartElement.dataset.earlyGoingTrendLabels || '[]'),
                            series: JSON.parse(chartElement.dataset.earlyGoingTrendSeries || '[]'),
                        };
                    } catch (error) {
                        return { labels: [], series: [] };
                    }
                }

                function renderChart(labels, series) {
                    if (typeof window.ApexCharts !== 'function') {
                        feedback.classList.remove('d-none');
                        feedback.textContent = 'Early Going Trend chart could not be loaded.';
                        return;
                    }

                    const options = {
                        chart: { type: 'line', height: 220, toolbar: { show: false }, zoom: { enabled: false } },
                        colors: ['#775DD0'],
                        series: [{ name: 'Early going employees', data: series }],
                        labels: labels,
                        xaxis: {
                            categories: labels,
                            tickAmount: Math.min(labels.length, 10),
                            labels: { rotate: -35, style: { fontSize: '11px' } },
                        },
                        yaxis: {
                            min: 0,
                            forceNiceScale: true,
                            labels: { formatter: function (value) { return Math.round(value); } },
                        },
                        stroke: { curve: 'smooth', width: 3 },
                        markers: { size: 4, colors: ['#775DD0'], strokeWidth: 2 },
                        grid: { borderColor: '#EEF0F5', strokeDashArray: 4 },
                        dataLabels: { enabled: false },
                        tooltip: { y: { formatter: function (value) { return numberFormatter.format(value) + ' early'; } } },
                    };

                    if (chart) {
                        chart.updateOptions(options);
                        chart.updateSeries(options.series);
                    } else {
                        chart = new window.ApexCharts(chartElement, options);
                        chart.render();
                    }
                }

                const initialData = parseChartData();
                renderChart(initialData.labels, initialData.series);

                periodSelect.addEventListener('change', function () {
                    const selectedPeriod = periodSelect.value;
                    card.setAttribute('aria-busy', 'true');
                    periodSelect.disabled = true;
                    feedback.classList.add('d-none');
                    feedback.textContent = '';

                    fetch(periodSelect.dataset.earlyGoingTrendUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': periodSelect.dataset.csrfToken,
                        },
                        body: JSON.stringify({ early_going_trend_period: selectedPeriod }),
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Early Going Trend request failed.');
                            }
                            return response.json();
                        })
                        .then(function (data) {
                            if (
                                !data
                                || data.earlyGoingTrendPeriod !== selectedPeriod
                                || !Array.isArray(data.earlyGoingTrendLabels)
                                || !Array.isArray(data.earlyGoingTrendSeries)
                                || data.earlyGoingTrendLabels.length !== data.earlyGoingTrendSeries.length
                                || !Number.isFinite(data.earlyGoingTrendTotal)
                                || data.earlyGoingTrendTotal < 0
                            ) {
                                throw new Error('Early Going Trend response is invalid.');
                            }

                            chartElement.dataset.earlyGoingTrendLabels = JSON.stringify(data.earlyGoingTrendLabels);
                            chartElement.dataset.earlyGoingTrendSeries = JSON.stringify(data.earlyGoingTrendSeries);
                            totalElement.textContent = numberFormatter.format(data.earlyGoingTrendTotal);
                            renderChart(data.earlyGoingTrendLabels, data.earlyGoingTrendSeries);
                            confirmedPeriod = data.earlyGoingTrendPeriod;
                        })
                        .catch(function () {
                            if (periodSelect.tomselect) {
                                periodSelect.tomselect.setValue(confirmedPeriod, true);
                            } else {
                                periodSelect.value = confirmedPeriod;
                            }
                            feedback.classList.remove('d-none');
                            feedback.textContent = 'Unable to update Early Going Trend. Please try again.';
                        })
                        .finally(function () {
                            periodSelect.disabled = false;
                            card.setAttribute('aria-busy', 'false');
                        });
                });
            });

            document.addEventListener('DOMContentLoaded', function () {
                const periodSelect = document.querySelector('[data-attendance-overview-period]');
                const statusCard = periodSelect && periodSelect.closest('[data-attendance-overview-card]');
                if (!periodSelect || !statusCard) {
                    return;
                }

                const feedback = statusCard.querySelector('[data-attendance-overview-feedback]');
                const countKeys = [
                    'present',
                    'partial_absent',
                    'complete_absent',
                    'leave',
                    'late',
                    'early',
                    'week_off',
                    'overtime',
                ];
                const chartLabels = [
                    'Present',
                    'Partial Absent',
                    'Complete Absent',
                    'Leave',
                    'Late',
                    'Early',
                    'Week Off',
                    'Overtime',
                ];
                const chartColors = [
                    '#03C95A',
                    '#FFC107',
                    '#E70D0D',
                    '#1B84FF',
                    '#0C4B5E',
                    '#775DD0',
                    '#8A8D93',
                    '#F26522',
                ];
                const chartCanvas = statusCard.querySelector('#attendance');
                const totalAttendance = statusCard.querySelector('[data-attendance-overview-total]');
                const numberFormatter = new Intl.NumberFormat();
                let confirmedPeriod = periodSelect.value;

                function updateChart(counts) {
                    const chart = window.Chart && window.Chart.getChart(chartCanvas);
                    if (!chart || !chart.data.datasets[0]) {
                        return false;
                    }

                    chart.data.labels = chartLabels;
                    chart.data.datasets[0].data = countKeys.map(function (key) {
                        return counts[key];
                    });
                    chart.data.datasets[0].backgroundColor = chartColors;
                    chart.update();

                    return true;
                }

                const initialCounts = {};
                countKeys.forEach(function (key) {
                    initialCounts[key] = Number(
                        statusCard.querySelector('[data-attendance-overview-count="' + key + '"]')
                            .dataset.attendanceOverviewCountValue
                    );
                });
                window.setTimeout(function () {
                    if (!updateChart(initialCounts)) {
                        feedback.classList.remove('d-none');
                        feedback.textContent = 'Attendance chart could not be loaded.';
                    }
                }, 0);

                periodSelect.addEventListener('change', function () {
                    const selectedPeriod = periodSelect.value;
                    statusCard.setAttribute('aria-busy', 'true');
                    periodSelect.disabled = true;
                    feedback.classList.add('d-none');
                    feedback.textContent = '';

                    fetch(periodSelect.dataset.attendanceOverviewUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': periodSelect.dataset.csrfToken,
                        },
                        body: JSON.stringify({ attendance_overview_period: selectedPeriod }),
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Attendance Overview request failed.');
                            }

                            return response.json();
                        })
                        .then(function (data) {
                            if (
                                !data
                                || data.attendanceOverviewPeriod !== selectedPeriod
                                || !Number.isFinite(data.attendanceOverviewTotal)
                                || data.attendanceOverviewTotal < 0
                                || !data.attendanceOverviewCounts
                                || countKeys.some(function (key) {
                                    return !Number.isFinite(data.attendanceOverviewCounts[key])
                                        || data.attendanceOverviewCounts[key] < 0;
                                })
                            ) {
                                throw new Error('Attendance Overview response is invalid.');
                            }

                            if (!updateChart(data.attendanceOverviewCounts)) {
                                throw new Error('Attendance Overview chart is unavailable.');
                            }

                            totalAttendance.textContent = numberFormatter.format(data.attendanceOverviewTotal);
                            totalAttendance.dataset.attendanceOverviewTotalValue =
                                String(data.attendanceOverviewTotal);
                            countKeys.forEach(function (key) {
                                const count = statusCard.querySelector('[data-attendance-overview-count="' + key + '"]');
                                count.textContent = numberFormatter.format(data.attendanceOverviewCounts[key]);
                                count.dataset.attendanceOverviewCountValue = String(data.attendanceOverviewCounts[key]);
                            });

                            confirmedPeriod = data.attendanceOverviewPeriod;
                            feedback.classList.add('d-none');
                            feedback.textContent = '';
                        })
                        .catch(function () {
                            if (periodSelect.tomselect) {
                                periodSelect.tomselect.setValue(confirmedPeriod, true);
                            } else {
                                periodSelect.value = confirmedPeriod;
                            }

                            feedback.classList.remove('d-none');
                            feedback.textContent = 'Unable to update Attendance Overview. Please try again.';
                        })
                        .finally(function () {
                            periodSelect.disabled = false;
                            statusCard.setAttribute('aria-busy', 'false');
                        });
                });
            });

            document.addEventListener('DOMContentLoaded', function () {
                const viewport = document.querySelector('[data-dashboard-marquee]');
                if (!viewport) {
                    return;
                }

                const track = viewport.querySelector('[data-dashboard-marquee-track]');
                if (!track) {
                    return;
                }

                const group = track.firstElementChild;
                if (!group) {
                    return;
                }

                const duplicate = group.cloneNode(true);
                duplicate.setAttribute('aria-hidden', 'true');
                duplicate.removeAttribute('inert');
                duplicate.querySelectorAll('[inert]').forEach(function (element) {
                    element.removeAttribute('inert');
                });
                duplicate.querySelectorAll('a').forEach(function (link) {
                    link.setAttribute('tabindex', '-1');
                });
                track.appendChild(duplicate);
                track.classList.add('is-moving');
                viewport.classList.add('is-animated');

                let position = 0;
                let previousTime = null;
                let paused = false;
                const speed = 35;
                const resetAt = () => group.getBoundingClientRect().width;
                const cards = Array.from(track.querySelectorAll('.dashboard-structure-card'));
                let cardCenters = [];

                track.addEventListener('click', function (event) {
                    const card = event.target.closest('.dashboard-structure-card[data-href]');
                    if (!card || !track.contains(card) || event.target.closest('a')) {
                        return;
                    }

                    window.location.assign(card.dataset.href);
                });

                function measureCardCenters() {
                    const viewportLeft = viewport.getBoundingClientRect().left;
                    cardCenters = cards.map(function (card) {
                        const curveY = card.style.getPropertyValue('--curve-y');
                        card.style.removeProperty('--curve-y');
                        const center = card.getBoundingClientRect().left + (card.offsetWidth / 2) - viewportLeft - position;
                        if (curveY) card.style.setProperty('--curve-y', curveY);
                        return center;
                    });
                }

                measureCardCenters();
                window.addEventListener('resize', measureCardCenters);

                viewport.addEventListener('mouseenter', function () {
                    paused = true;
                });
                viewport.addEventListener('mouseleave', function () {
                    paused = false;
                    previousTime = null;
                });
                viewport.addEventListener('focusin', function () {
                    paused = true;
                });
                viewport.addEventListener('focusout', function () {
                    paused = false;
                    previousTime = null;
                });

                function move(time) {
                    if (previousTime === null) {
                        previousTime = time;
                    }

                    if (!paused) {
                        position -= ((time - previousTime) / 1000) * speed;
                        const resetPosition = resetAt();
                        if (resetPosition > 0 && position <= -resetPosition) {
                            position += resetPosition;
                        }
                        track.style.transform = `translateX(${position}px)`;
                        updateCurve();
                    }

                    previousTime = time;
                    window.requestAnimationFrame(move);
                }

                function updateCurve() {
                    const viewportCenter = viewport.clientWidth / 2;

                    cards.forEach(function (card, index) {
                        const cardCenter = cardCenters[index] + position;
                        const distance = (cardCenter - viewportCenter) / Math.max(viewportCenter + (card.offsetWidth / 2), 1);
                        const edgeDistance = Math.min(Math.abs(distance), 1);
                        const rotation = Math.max(-16, Math.min(16, distance * -24));
                        const curveY = 30 - Math.pow(edgeDistance, 1.8) * 80;
                        const face = card.querySelector('.card');
                        card.style.setProperty('--curve-y', `${curveY.toFixed(2)}px`);
                        if (face) {
                            face.style.setProperty('--curve-rotation', `${rotation.toFixed(2)}deg`);
                        }
                    });
                }

                window.requestAnimationFrame(move);
            });
        </script>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var rangeForm = document.getElementById('leave-conflict-range-form');
                var rangeInput = document.getElementById('leave-conflict-date-range');
                if (!rangeForm || !rangeInput) {
                    return;
                }
                if (typeof window.flatpickr !== 'function') {
                    throw new Error('The date range picker is unavailable.');
                }

                var card = document.querySelector('[data-leave-conflict-card]');
                var chart = card.querySelector('[data-leave-conflict-chart]');
                var timeline = chart.querySelector('[data-leave-conflict-timeline]');
                var feedback = card.querySelector('[data-leave-conflict-feedback]');
                var conflictCount = card.querySelector('[data-leave-conflict-count]');
                var noOverlaps = card.querySelector('[data-leave-conflict-no-overlaps]');
                var startInput = rangeForm.querySelector('[data-leave-conflict-start]');
                var endInput = rangeForm.querySelector('[data-leave-conflict-end]');
                var confirmedStart = startInput.value;
                var confirmedEnd = endInput.value;
                var activeRequest = null;
                var currentUrl = new URL(window.location.href);
                var hadLegacyRangeQuery = currentUrl.searchParams.has('leave_conflict_start')
                    || currentUrl.searchParams.has('leave_conflict_end');
                if (hadLegacyRangeQuery) {
                    currentUrl.searchParams.delete('leave_conflict_start');
                    currentUrl.searchParams.delete('leave_conflict_end');
                    window.history.replaceState(null, '', currentUrl);
                }

                var parseLocalDate = function (value) {
                    var parts = value.split('-').map(Number);
                    return new Date(parts[0], parts[1] - 1, parts[2]);
                };

                var formatDate = function (date) {
                    var parsedDate = new Date(date + 'T00:00:00');
                    return Number.isNaN(parsedDate.getTime())
                        ? date
                        : parsedDate.toLocaleDateString(undefined, { day: '2-digit', month: 'short' });
                };

                var createElement = function (tagName, className, text) {
                    var element = document.createElement(tagName);
                    if (className) {
                        element.className = className;
                    }
                    if (text !== undefined) {
                        element.textContent = text;
                    }

                    return element;
                };

                var renderTimeline = function (data) {
                    var days = data.days;
                    var rows = data.rows;
                    if (
                        !Array.isArray(days)
                        || days.length === 0
                        || !Array.isArray(rows)
                        || !Number.isInteger(data.conflict_date_count)
                        || data.conflict_date_count < 0
                    ) {
                        throw new Error('The leave conflict response is invalid.');
                    }

                    timeline.replaceChildren();
                    timeline.style.gridTemplateColumns =
                        '220px repeat(' + days.length + ', minmax(24px, 1fr))';
                    timeline.style.minWidth = (220 + 24 * days.length) + 'px';
                    timeline.appendChild(createElement('div', 'leave-conflict-heading', 'Person / leave type'));

                    days.forEach(function (day) {
                        if (
                            !day
                            || typeof day.label !== 'string'
                            || typeof day.date !== 'string'
                            || !Array.isArray(day.conflicts)
                        ) {
                            throw new Error('The leave conflict date data is invalid.');
                        }

                        var hasConflict = day.conflicts.length > 0;
                        var dayElement = createElement(
                            'div',
                            'leave-conflict-day' + (hasConflict ? ' is-conflict' : ''),
                            day.label
                        );
                        dayElement.title = hasConflict
                            ? 'Overlapping leave: ' + day.conflicts.join(', ')
                            : day.date;
                        timeline.appendChild(dayElement);
                    });

                    if (rows.length === 0) {
                        var emptyMessage = createElement(
                            'p',
                            'text-muted p-3 mb-0',
                            'No pending or approved leave requests for this date range.'
                        );
                        emptyMessage.style.gridColumn = '1 / -1';
                        timeline.appendChild(emptyMessage);
                    } else {
                        rows.forEach(function (row) {
                            if (
                                !row
                                || !Number.isInteger(row.employee_id)
                                || typeof row.employee !== 'string'
                                || !Array.isArray(row.leaves)
                                || !Array.isArray(row.segments)
                                || row.leaves.some(function (leave) {
                                    return !leave
                                        || !Number.isInteger(leave.application_id)
                                        || typeof leave.leave_type !== 'string'
                                        || typeof leave.from !== 'string'
                                        || typeof leave.to !== 'string';
                                })
                            ) {
                                throw new Error('The leave conflict employee data is invalid.');
                            }

                            var leaveDescriptions = row.leaves.map(function (leave) {
                                return leave.leave_type + ' · '
                                    + formatDate(leave.from) + '–' + formatDate(leave.to);
                            });
                            var employee = createElement('div', 'leave-conflict-person');
                            employee.appendChild(createElement('strong', '', row.employee));
                            var leaveDetails = createElement(
                                'small',
                                '',
                                leaveDescriptions.join('; ')
                            );
                            leaveDetails.title = leaveDescriptions.join('; ');
                            employee.appendChild(leaveDetails);
                            timeline.appendChild(employee);

                            var track = createElement('div', 'leave-conflict-track');
                            track.style.gridColumn = '2 / -1';
                            track.style.gridTemplateColumns =
                                'repeat(' + days.length + ', minmax(24px, 1fr))';
                            row.segments.forEach(function (segment) {
                                if (
                                    !segment
                                    || !Number.isInteger(segment.start)
                                    || !Number.isInteger(segment.end)
                                    || segment.start < 1
                                    || segment.end > days.length + 1
                                    || segment.end <= segment.start
                                ) {
                                    throw new Error('The leave conflict segment data is invalid.');
                                }

                                var bar = createElement(
                                    'span',
                                    'leave-conflict-bar' + (segment.conflict ? ' is-conflict' : '')
                                );
                                bar.style.gridColumn = segment.start + ' / ' + segment.end;
                                bar.title = segment.title || row.employee + ' — ' + row.leave_type;
                                bar.setAttribute('aria-label', bar.title);
                                track.appendChild(bar);
                            });
                            timeline.appendChild(track);
                        });
                    }

                    conflictCount.textContent = data.conflict_date_count + ' conflict dates';
                    noOverlaps.classList.toggle(
                        'd-none',
                        rows.length === 0 || data.conflict_date_count !== 0
                    );
                };

                var loadRange = function (dates, picker) {
                    if (dates.length === 0) {
                        return;
                    }

                    var startDate = dates[0];
                    var endDate = dates[1] || dates[0];
                    var startValue = picker.formatDate(startDate, 'Y-m-d');
                    var endValue = picker.formatDate(endDate, 'Y-m-d');
                    if (activeRequest) {
                        activeRequest.abort();
                    }

                    var requestController = new AbortController();
                    activeRequest = requestController;
                    card.setAttribute('aria-busy', 'true');
                    feedback.classList.add('d-none');
                    feedback.textContent = '';

                    fetch(rangeForm.dataset.url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                            'X-CSRF-TOKEN': rangeForm.dataset.csrfToken
                        },
                        body: new URLSearchParams({
                            leave_conflict_start: startValue,
                            leave_conflict_end: endValue
                        }),
                        signal: requestController.signal
                    })
                        .then(function (response) {
                            return response.json().then(function (data) {
                                if (!response.ok) {
                                    throw new Error(data.message || 'Unable to load leave conflicts.');
                                }

                                return data;
                            });
                        })
                        .then(function (data) {
                            if (
                                data.leaveConflictStartDate !== startValue
                                || data.leaveConflictEndDate !== endValue
                                || !data.leaveConflictTimeline
                            ) {
                                throw new Error('The leave conflict response does not match the selected dates.');
                            }

                            renderTimeline(data.leaveConflictTimeline);
                            startInput.value = startValue;
                            endInput.value = endValue;
                            confirmedStart = startValue;
                            confirmedEnd = endValue;
                            rangeInput.dataset.startDate = startValue;
                            rangeInput.dataset.endDate = endValue;
                        })
                        .catch(function (error) {
                            if (error.name === 'AbortError' || activeRequest !== requestController) {
                                return;
                            }

                            picker.setDate([
                                parseLocalDate(confirmedStart),
                                parseLocalDate(confirmedEnd)
                            ], false);
                            startInput.value = confirmedStart;
                            endInput.value = confirmedEnd;
                            feedback.classList.remove('d-none');
                            feedback.textContent = error.message || 'Unable to load leave conflicts.';
                        })
                        .finally(function () {
                            if (activeRequest === requestController) {
                                activeRequest = null;
                                card.setAttribute('aria-busy', 'false');
                            }
                        });
                };

                window.flatpickr(rangeInput, {
                    mode: 'range',
                    dateFormat: 'd/m/Y',
                    defaultDate: [
                        parseLocalDate(rangeInput.dataset.startDate),
                        parseLocalDate(rangeInput.dataset.endDate)
                    ],
                    onChange: function (dates, dateString, picker) {
                        if (dates.length === 2) {
                            loadRange(dates, picker);
                        }
                    },
                    onClose: function (dates, dateString, picker) {
                        if (dates.length === 1) {
                            loadRange(dates, picker);
                        }
                    }
                });
            });
        </script>
    @endpush

    @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    var chartElement = document.getElementById('employee-overtime-chart');
                    if (!chartElement) {
                        return;
                    }

                    var rangeForm = document.getElementById('employee-overtime-range-form');
                    var rangeInput = document.getElementById('employee-overtime-date-range');
                    var startInput = rangeForm.querySelector('[data-overtime-start]');
                    var endInput = rangeForm.querySelector('[data-overtime-end]');
                    var chartPeriod = document.querySelector('[data-overtime-chart-period]');
                    var chartViewport = chartElement.closest('[data-overtime-chart-viewport]');
                    var scrollHint = document.querySelector('[data-overtime-chart-scroll-hint]');
                    var widget = chartElement.closest('[data-overtime-widget]');
                    var chartError = document.querySelector('[data-overtime-chart-error]');
                    if (typeof window.ApexCharts !== 'function') {
                        chartError.classList.remove('d-none');
                        chartError.textContent = 'The overtime chart could not be loaded.';
                        return;
                    }
                    if (typeof window.flatpickr !== 'function') {
                        chartError.classList.remove('d-none');
                        chartError.textContent = 'The overtime date range picker could not be loaded.';
                        return;
                    }

                    var chartData = @json($employeeOvertimeChart);
                    if (!chartData || !Array.isArray(chartData.employees)) {
                        chartError.classList.remove('d-none');
                        chartError.textContent = 'The overtime chart data is invalid.';
                        return;
                    }
                    var employees = chartData.employees;
                    var confirmedStart = startInput.value;
                    var confirmedEnd = endInput.value;
                    var activeChartRequest = null;
                    var activeDetailsRequest = null;
                    var modalElement = document.getElementById('employee-overtime-details-modal');
                    var modalTitle = document.getElementById('employee-overtime-details-title');
                    var modalPeriod = modalElement.querySelector('[data-overtime-details-period]');
                    var modalError = modalElement.querySelector('[data-overtime-details-error]');
                    var modalLoading = modalElement.querySelector('[data-overtime-details-loading]');
                    var modalRows = modalElement.querySelector('[data-overtime-details-rows]');
                    var modalPerPage = modalElement.querySelector('[data-overtime-details-per-page]');
                    var modalPagination = modalElement.querySelector('[data-overtime-details-pagination]');
                    var modalPaginationSummary = modalElement.querySelector('[data-overtime-details-pagination-summary]');
                    var modalPaginationLinks = modalElement.querySelector('[data-overtime-details-pagination-links]');
                    var activeDetailsEmployee = null;
                    var modal = typeof window.bootstrap?.Modal === 'function'
                        ? window.bootstrap.Modal.getOrCreateInstance(modalElement)
                        : null;

                    var chartWidth = function (employeeCount) {
                        return employeeCount > 10 ? employeeCount * 120 : '100%';
                    };
                    var syncChartWidth = function (employeeCount) {
                        var width = chartWidth(employeeCount);
                        chartElement.style.width = typeof width === 'number' ? width + 'px' : width;
                        if (employeeCount > 10) {
                        chartViewport.tabIndex = 0;
                        chartViewport.setAttribute('aria-label', 'Scrollable employee overtime chart');
                            scrollHint.classList.remove('d-none');
                        } else {
                            chartViewport.removeAttribute('tabindex');
                            chartViewport.removeAttribute('aria-label');
                            scrollHint.classList.add('d-none');
                        }
                        return width;
                    };
                    var initialChartWidth = syncChartWidth(employees.length);

                    var parseLocalDate = function (value) {
                        var parts = value.split('-').map(Number);
                        return new Date(parts[0], parts[1] - 1, parts[2]);
                    };

                    var formatDuration = function (minutes) {
                        var hours = Math.floor(minutes / 60);
                        var remainingMinutes = minutes % 60;
                        return hours + 'h ' + String(remainingMinutes).padStart(2, '0') + 'm';
                    };

                    var formatDate = function (value) {
                        var date = new Date(value + 'T00:00:00');
                        return Number.isNaN(date.getTime())
                            ? value
                            : date.toLocaleDateString(undefined, {
                                day: '2-digit',
                                month: 'short',
                                year: 'numeric'
                            });
                    };

                    var appendCell = function (row, value) {
                        var cell = document.createElement('td');
                        cell.textContent = value === null || value === undefined || value === ''
                            ? '—'
                            : String(value);
                        row.appendChild(cell);
                    };

                    var renderDetailsPagination = function (pagination) {
                        var firstItem = pagination.total === 0
                            ? 0
                            : (pagination.current_page - 1) * pagination.per_page + 1;
                        var lastItem = Math.min(pagination.current_page * pagination.per_page, pagination.total);
                        modalPaginationSummary.textContent = pagination.total === 0
                            ? 'No records to show'
                            : 'Showing ' + firstItem + '-' + lastItem + ' of ' + pagination.total + ' entries';
                        modalPaginationLinks.replaceChildren();

                        var addPage = function (label, page, className, ariaLabel, title) {
                            var button = document.createElement('button');
                            button.type = 'button';
                            button.textContent = label;
                            if (className) {
                                button.className = className;
                            }
                            if (ariaLabel) {
                                button.setAttribute('aria-label', ariaLabel);
                            }
                            if (title) {
                                button.title = title;
                            }
                            if (className === 'gridjs-currentPage') {
                                button.setAttribute('aria-current', 'page');
                            }
                            if (page !== null) {
                                button.dataset.overtimeDetailsPage = String(page);
                            } else {
                                button.disabled = true;
                            }
                            modalPaginationLinks.appendChild(button);
                        };

                        var addPageNumber = function (page) {
                            addPage(
                                String(page),
                                page === pagination.current_page ? null : page,
                                page === pagination.current_page ? 'gridjs-currentPage' : '',
                                'Page ' + page,
                            );
                        };

                        var addSpread = function () {
                            var spread = document.createElement('button');
                            spread.type = 'button';
                            spread.className = 'gridjs-spread';
                            spread.textContent = '...';
                            spread.disabled = true;
                            spread.setAttribute('aria-hidden', 'true');
                            modalPaginationLinks.appendChild(spread);
                        };

                        addPage(
                            '',
                            pagination.current_page > 1 ? pagination.current_page - 1 : null,
                            '',
                            'Previous page',
                            'Previous',
                        );
                        if (pagination.last_page <= 7) {
                            for (var page = 1; page <= pagination.last_page; page++) {
                                addPageNumber(page);
                            }
                        } else if (pagination.current_page < 4) {
                            for (var page = 1; page <= 4; page++) {
                                addPageNumber(page);
                            }
                            addSpread();
                            addPageNumber(pagination.last_page);
                        } else if (pagination.current_page > pagination.last_page - 3) {
                            addPageNumber(1);
                            addSpread();
                            for (var page = pagination.last_page - 3; page <= pagination.last_page; page++) {
                                addPageNumber(page);
                            }
                        } else {
                            addPageNumber(1);
                            addSpread();
                            for (
                                var page = pagination.current_page - 1;
                                page <= pagination.current_page + 1;
                                page++
                            ) {
                                addPageNumber(page);
                            }
                            addSpread();
                            addPageNumber(pagination.last_page);
                        }
                        addPage(
                            '',
                            pagination.current_page < pagination.last_page ? pagination.current_page + 1 : null,
                            '',
                            'Next page',
                            'Next',
                        );
                    };

                    var loadEmployeeDetails = function (employee, page, perPage) {
                        if (!modal) {
                            chartError.classList.remove('d-none');
                            chartError.textContent = 'The overtime details dialog could not be opened.';
                            return;
                        }

                        if (activeDetailsRequest) {
                            activeDetailsRequest.abort();
                        }
                        var requestController = new AbortController();
                        activeDetailsRequest = requestController;
                        activeDetailsEmployee = employee;
                        modalTitle.textContent = employee.employee + ' — Overtime Details';
                        modalPeriod.textContent = chartData.period;
                        modalError.classList.add('d-none');
                        modalError.textContent = '';
                        modalLoading.classList.remove('d-none');
                        modalPagination.classList.add('d-none');
                        modalRows.replaceChildren();
                        modal.show();

                        fetch(rangeForm.dataset.detailsUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                                'X-CSRF-TOKEN': rangeForm.dataset.csrfToken
                            },
                            body: new URLSearchParams({
                                user_id: employee.user_id,
                                overtime_start: chartData.start_date,
                                overtime_end: chartData.end_date,
                                page: page,
                                per_page: perPage
                            }),
                            signal: requestController.signal
                        })
                            .then(function (response) {
                                return response.json().then(function (data) {
                                    if (!response.ok) {
                                        throw new Error(data.message || 'Unable to load overtime details.');
                                    }
                                    return data;
                                });
                            })
                            .then(function (data) {
                                if (
                                    data.employee !== employee.employee
                                    || data.period !== chartData.period
                                    || data.start_date !== chartData.start_date
                                    || data.end_date !== chartData.end_date
                                    || !Array.isArray(data.records)
                                    || !data.pagination
                                    || !Number.isInteger(data.pagination.current_page)
                                    || !Number.isInteger(data.pagination.last_page)
                                    || !Number.isInteger(data.pagination.per_page)
                                    || !Number.isInteger(data.pagination.total)
                                    || data.pagination.current_page < 1
                                    || data.pagination.current_page > data.pagination.last_page
                                    || data.pagination.per_page !== perPage
                                    || data.records.length > data.pagination.per_page
                                ) {
                                    throw new Error('The overtime details response is invalid.');
                                }

                                modalPeriod.textContent = data.period;
                                if (data.records.length === 0) {
                                    var emptyRow = document.createElement('tr');
                                    var emptyCell = document.createElement('td');
                                    emptyCell.colSpan = 11;
                                    emptyCell.className = 'text-center text-muted';
                                    emptyCell.textContent = 'No overtime records for this employee in this period.';
                                    emptyRow.appendChild(emptyCell);
                                    modalRows.appendChild(emptyRow);
                                } else {
                                    data.records.forEach(function (record) {
                                        var row = document.createElement('tr');
                                        appendCell(row, formatDate(record.date));
                                        appendCell(row, record.shift);
                                        appendCell(row, [record.shift_in, record.shift_out].filter(Boolean).join(' – '));
                                        appendCell(row, record.in_time);
                                        appendCell(row, record.out_time);
                                        appendCell(row, formatDuration(record.work_minutes));
                                        appendCell(row, formatDuration(record.row_overtime_minutes));
                                        appendCell(row, formatDuration(record.total_overtime_minutes));
                                        appendCell(row, formatDuration(record.approved_overtime_minutes));
                                        appendCell(row, record.status);
                                        appendCell(row, record.remarks);
                                        modalRows.appendChild(row);
                                    });
                                }
                                modalPerPage.value = String(data.pagination.per_page);
                                renderDetailsPagination(data.pagination);
                                modalPagination.classList.remove('d-none');
                            })
                            .catch(function (error) {
                                if (error.name === 'AbortError' || activeDetailsRequest !== requestController) {
                                    return;
                                }
                                modalError.classList.remove('d-none');
                                modalError.textContent = error.message || 'Unable to load overtime details.';
                            })
                            .finally(function () {
                                if (activeDetailsRequest === requestController) {
                                    activeDetailsRequest = null;
                                    modalLoading.classList.add('d-none');
                                }
                            });
                    };

                    modalPerPage.addEventListener('change', function () {
                        if (activeDetailsEmployee) {
                            loadEmployeeDetails(activeDetailsEmployee, 1, Number(modalPerPage.value));
                        }
                    });
                    modalPaginationLinks.addEventListener('click', function (event) {
                        var pageButton = event.target.closest('[data-overtime-details-page]');
                        if (pageButton && activeDetailsEmployee) {
                            loadEmployeeDetails(
                                activeDetailsEmployee,
                                Number(pageButton.dataset.overtimeDetailsPage),
                                Number(modalPerPage.value),
                            );
                        }
                    });

                    var seriesForEmployees = function (employeeRows) {
                        return [
                            {
                                name: 'Recorded overtime',
                                data: employeeRows.map(function (employee) {
                                    return employee.total_minutes / 60;
                                })
                            },
                            {
                                name: 'Approved overtime',
                                data: employeeRows.map(function (employee) {
                                    return employee.approved_minutes / 60;
                                })
                            }
                        ];
                    };

                    var loadRange = function (dates, picker) {
                        if (dates.length === 0) {
                            return;
                        }

                        var startValue = picker.formatDate(dates[0], 'Y-m-d');
                        var endValue = picker.formatDate(dates[1] || dates[0], 'Y-m-d');
                        if (activeChartRequest) {
                            activeChartRequest.abort();
                        }
                        if (activeDetailsRequest) {
                            activeDetailsRequest.abort();
                        }

                        var requestController = new AbortController();
                        activeChartRequest = requestController;
                        widget.setAttribute('aria-busy', 'true');
                        chartError.classList.add('d-none');
                        chartError.textContent = '';

                        fetch(rangeForm.dataset.chartUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                                'X-CSRF-TOKEN': rangeForm.dataset.csrfToken
                            },
                            body: new URLSearchParams({
                                overtime_start: startValue,
                                overtime_end: endValue
                            }),
                            signal: requestController.signal
                        })
                            .then(function (response) {
                                return response.json().then(function (data) {
                                    if (!response.ok) {
                                        throw new Error(data.message || 'Unable to load overtime chart data.');
                                    }
                                    return data;
                                });
                            })
                            .then(function (data) {
                                if (activeChartRequest !== requestController) {
                                    return;
                                }
                                if (
                                    data.start_date !== startValue
                                    || data.end_date !== endValue
                                    || typeof data.period !== 'string'
                                    || !Array.isArray(data.employees)
                                ) {
                                    throw new Error('The overtime chart response does not match the selected dates.');
                                }

                                chartData = data;
                                employees = data.employees;
                                var width = syncChartWidth(employees.length);
                                chartPeriod.textContent = data.period;
                                startInput.value = startValue;
                                endInput.value = endValue;
                                confirmedStart = startValue;
                                confirmedEnd = endValue;
                                rangeInput.dataset.startDate = startValue;
                                rangeInput.dataset.endDate = endValue;
                                chartViewport.scrollLeft = 0;

                                return chart.updateOptions({
                                    chart: { width: width },
                                    series: seriesForEmployees(employees),
                                    xaxis: {
                                        categories: employees.map(function (employee) {
                                            return employee.employee;
                                        }),
                                        labels: { rotate: -45 }
                                    },
                                    noData: { text: 'No overtime recorded for this date range.' }
                                });
                            })
                            .catch(function (error) {
                                if (error.name === 'AbortError' || activeChartRequest !== requestController) {
                                    return;
                                }
                                picker.setDate([
                                    parseLocalDate(confirmedStart),
                                    parseLocalDate(confirmedEnd)
                                ], false);
                                startInput.value = confirmedStart;
                                endInput.value = confirmedEnd;
                                chartError.classList.remove('d-none');
                                chartError.textContent = error.message || 'Unable to load overtime chart data.';
                            })
                            .finally(function () {
                                if (activeChartRequest === requestController) {
                                    activeChartRequest = null;
                                    widget.setAttribute('aria-busy', 'false');
                                }
                            });
                    };

                    var widthWidget = chartElement.closest('[data-dashboard-static-widget="employee-overtime"]');
                    var widthSelect = widthWidget.querySelector('[data-overtime-widget-width-select]');
                    var customWidthInput = widthWidget.querySelector('[data-overtime-widget-custom-width]');
                    var widthSelectContainer = widthWidget.querySelector('.dashboard-widget-width-select-container');
                    var widthStorageKey = 'dashboard-employee-overtime-width:' + widthWidget.dataset.dashboardLayoutUser;
                    var applyWidth = function (selection, customColumns, save) {
                        var isCustom = selection === 'custom';
                        var width = isCustom ? String(customColumns || '12') : String(selection);
                        var numericWidth = Number(width);
                        if (
                            (isCustom && (!/^\d+$/.test(width) || numericWidth < 1 || numericWidth > 12))
                            || (!isCustom && ['4', '6', '12', 'auto'].indexOf(width) === -1)
                        ) {
                            isCustom = false;
                            width = '12';
                        }

                        widthWidget.style.gridColumn = 'span ' + (width === 'auto' ? 12 : Number(width));
                        widthWidget.dataset.dashboardWidgetWidth = width;
                        widthWidget.dataset.dashboardWidgetWidthMode = isCustom ? 'custom' : 'preset';
                        widthSelect.value = isCustom ? 'custom' : width;
                        if (widthSelect.tomselect) {
                            widthSelect.tomselect.setValue(widthSelect.value, true);
                        }
                        customWidthInput.value = isCustom ? width : customWidthInput.value;
                        customWidthInput.hidden = !isCustom;
                        customWidthInput.style.display = isCustom ? 'block' : 'none';
                        widthSelectContainer.classList.toggle('is-custom-width', isCustom);
                        widthSelectContainer.style.display = isCustom ? 'grid' : 'flex';
                        widthSelectContainer.style.width = isCustom ? '184px' : '82px';
                        widthSelectContainer.style.flexBasis = isCustom ? '184px' : '82px';
                        widthSelectContainer.style.gridTemplateColumns = isCustom ? '96px 80px' : '';

                        var selectWrapper = widthSelectContainer.querySelector('.ts-wrapper');
                        if (selectWrapper) {
                            var selectWidth = isCustom ? '96px' : '82px';
                            selectWrapper.style.setProperty('width', selectWidth, 'important');
                            selectWrapper.style.setProperty('min-width', isCustom ? '0' : selectWidth);
                            selectWrapper.style.setProperty('max-width', selectWidth);
                        }
                        if (save) {
                            localStorage.setItem(widthStorageKey, isCustom ? 'custom:' + width : width);
                        }
                    };

                    var savedWidth = localStorage.getItem(widthStorageKey);
                    if (savedWidth && savedWidth.indexOf('custom:') === 0) {
                        applyWidth('custom', savedWidth.substring(7), false);
                    } else {
                        applyWidth(savedWidth || '12', '', false);
                    }

                    var handleWidthChange = function () {
                        var selection = widthSelect.value;
                        if (
                            selection === 'custom'
                            && widthWidget.dataset.dashboardWidgetWidthMode !== 'custom'
                        ) {
                            customWidthInput.value = widthWidget.dataset.dashboardWidgetWidth === 'auto'
                                ? '3'
                                : widthWidget.dataset.dashboardWidgetWidth;
                        }
                        if (selection === 'custom' && !customWidthInput.checkValidity()) {
                            customWidthInput.reportValidity();
                            return;
                        }
                        applyWidth(
                            selection,
                            selection === 'custom' ? customWidthInput.value : '',
                            true
                        );
                    };
                    if (widthSelect.tomselect && typeof widthSelect.tomselect.on === 'function') {
                        widthSelect.tomselect.on('change', handleWidthChange);
                    } else {
                        widthSelect.addEventListener('change', handleWidthChange);
                    }
                    customWidthInput.addEventListener('input', function () {
                        if (customWidthInput.checkValidity()) {
                            applyWidth('custom', customWidthInput.value, true);
                        }
                    });
                    customWidthInput.addEventListener('change', function () {
                        if (!customWidthInput.checkValidity()) {
                            customWidthInput.reportValidity();
                        }
                    });

                    var chart = new window.ApexCharts(chartElement, {
                        chart: {
                            width: initialChartWidth,
                            height: 350,
                            type: 'bar',
                            toolbar: { show: false },
                            events: {
                                dataPointSelection: function (event, chartContext, config) {
                                    var employee = employees[config.dataPointIndex];
                                    if (employee) {
                                        loadEmployeeDetails(employee, 1, Number(modalPerPage.value));
                                    }
                                }
                            }
                        },
                        plotOptions: {
                            bar: {
                                horizontal: false,
                                columnWidth: '55%',
                                endingShape: 'rounded'
                            }
                        },
                        colors: ['#F26522', '#4361ee'],
                        dataLabels: { enabled: false },
                        stroke: {
                            show: true,
                            width: 2,
                            colors: ['transparent']
                        },
                        series: seriesForEmployees(employees),
                        xaxis: {
                            categories: employees.map(function (employee) {
                                return employee.employee;
                            }),
                            labels: { rotate: -45 }
                        },
                        yaxis: {
                            min: 0,
                            title: { text: 'Overtime (hours)' },
                            labels: {
                                formatter: function (value) {
                                    return Number(value).toFixed(1);
                                }
                            }
                        },
                        fill: { opacity: 1 },
                        tooltip: {
                            y: {
                                formatter: function (value) {
                                    return Number(value).toFixed(2) + ' hours';
                                }
                            }
                        },
                        noData: {
                            text: 'No overtime recorded this month.'
                        }
                    });
                    chart.render().catch(function (error) {
                        chartError.classList.remove('d-none');
                        chartError.textContent = error.message || 'The overtime chart could not be rendered.';
                    });

                    var rangeInput = document.getElementById('employee-overtime-date-range');
                    window.flatpickr(rangeInput, {
                        mode: 'range',
                        dateFormat: 'd/m/Y',
                        defaultDate: [
                            parseLocalDate(rangeInput.dataset.startDate),
                            parseLocalDate(rangeInput.dataset.endDate)
                        ],
                        onChange: function (dates, dateString, picker) {
                            if (dates.length === 2) {
                                loadRange(dates, picker);
                            }
                        },
                        onClose: function (dates, dateString, picker) {
                            if (dates.length === 1) {
                                loadRange(dates, picker);
                            }
                        }
                    });
                });
            </script>
    @endpush

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var birthdayWishContainer = document.querySelector('[data-birthday-wishes-url]');
                var birthdayWishElements = document.querySelectorAll('[data-birthday-wish]');
                if (!birthdayWishContainer || birthdayWishElements.length === 0) {
                    return;
                }

                var wishesUrl = new URL(birthdayWishContainer.dataset.birthdayWishesUrl, window.location.origin);
                wishesUrl.searchParams.set('count', String(birthdayWishElements.length));

                fetch(wishesUrl.toString(), {
                    headers: { 'Accept': 'application/json' }
                })
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('Birthday wishes request failed with status ' + response.status);
                        }

                        return response.json();
                    })
                    .then(function (data) {
                        if (!Array.isArray(data.wishes) || data.wishes.length !== birthdayWishElements.length) {
                            throw new Error('Birthday wishes response had an unexpected format.');
                        }

                        data.wishes.forEach(function (wish, index) {
                            if (typeof wish !== 'string' || wish.trim() === '') {
                                throw new Error('Birthday wishes response contained an invalid wish.');
                            }

                            var prefix = birthdayWishElements[index].dataset.birthdayWish === 'tomorrow'
                                ? 'Early birthday wishes! '
                                : 'Happy Birthday! ';
                            birthdayWishElements[index].textContent = prefix + wish;
                        });
                    })
                    .catch(function (error) {
                        console.error('Unable to refresh birthday wishes.', error);
                        var status = birthdayWishContainer.querySelector('[data-birthday-wishes-status]');
                        if (status) {
                            status.classList.remove('d-none');
                        }
                    });
            });
        </script>
    @endpush

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var announcementModal = document.getElementById('announcement-detail-modal');
                var announcementModalContent = announcementModal
                    ? announcementModal.querySelector('[data-announcement-modal-content]')
                    : null;

                if (!announcementModal || !announcementModalContent) {
                    return;
                }

                announcementModal.addEventListener('show.bs.modal', function (event) {
                    var trigger = event.relatedTarget;
                    var url = trigger && trigger.dataset.announcementModalUrl;
                    announcementModalContent.innerHTML =
                        '<div class="text-center py-4"><span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span><span class="visually-hidden">Loading announcement details</span></div>';

                    if (!url) {
                        announcementModalContent.textContent = 'Announcement details could not be loaded.';
                        return;
                    }

                    fetch(url, {
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'text/html',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                        .then(function (response) {
                            if (response.redirected || !response.ok) {
                                throw new Error('Announcement details request failed with status ' + response.status);
                            }

                            return response.text();
                        })
                        .then(function (html) {
                            announcementModalContent.innerHTML = html;
                        })
                        .catch(function (error) {
                            console.error('Unable to load announcement details.', error);
                            announcementModalContent.innerHTML =
                                '<div class="alert alert-danger mb-0" role="alert">Announcement details could not be loaded. Please try again.</div>';
                        });
                });
            });
        </script>
    @endpush

    <div class="modal fade" id="live-punch-modal" data-live-punch-channel="{{ 'tenant.'.tenant('id').'.dashboard' }}" data-live-punch-url="{{ url('/dashboard/live-punch') }}" data-live-punch-enabled="{{ $livePunchEnabled ? '1' : '0' }}" data-live-punch-show-live="{{ $livePunchShowLive ? '1' : '0' }}" data-live-punch-show-processed="{{ $livePunchShowLate || $livePunchShowEarly ? '1' : '0' }}" data-live-punch-cursor="{{ $livePunchCursor }}" data-processed-punch-cursor="{{ $processedPunchCursor }}" tabindex="-1" aria-labelledby="live-punch-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="live-punch-modal-title">Live Punch</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <div class="avatar avatar-lg mx-auto mb-3 bg-primary-transparent">
                        <i class="ti ti-fingerprint fs-28"></i>
                    </div>
                    <h5 class="mb-2" data-live-punch-name>-</h5>
                    <div class="mb-2">
                        <span class="badge" data-live-punch-direction>-</span>
                    </div>
                    <p class="mb-1" data-live-punch-machine>Machine: -</p>
                    <p class="text-muted mb-0" data-live-punch-time>-</p>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var modalElement = document.getElementById('live-punch-modal');
                var channelName = modalElement ? modalElement.dataset.livePunchChannel : '';
                var lastPunchId = modalElement ? Number(modalElement.dataset.livePunchCursor || 0) : 0;
                var lastProcessedPunchId = modalElement ? Number(modalElement.dataset.processedPunchCursor || 0) : 0;
                var pollUrl = modalElement ? modalElement.dataset.livePunchUrl : '';
                var popUpEnabled = modalElement && modalElement.dataset.livePunchEnabled === '1';
                var livePunchEnabled = modalElement && modalElement.dataset.livePunchShowLive === '1';
                var processedPunchEnabled = modalElement && modalElement.dataset.livePunchShowProcessed === '1';
                if (!modalElement || !popUpEnabled || (!livePunchEnabled && !processedPunchEnabled)) {
                    return;
                }

                if (typeof window.bootstrap === 'undefined') {
                    console.error('Live punch popup is unavailable: Bootstrap Modal is not loaded.');
                    return;
                }
                if (!pollUrl) {
                    console.error('Live punch polling endpoint is missing.');
                    return;
                }

                var modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalElement);
                var closeTimer = null;
                var pendingPunches = [];
                var isPunchVisible = false;
                var pollPromises = { live: null, processed: null };
                var pollErrorLogged = false;
                var pollTimer = null;
                var reconciliationTimer = null;
                var connectionTimeout = null;
                var hasSubscribed = false;
                var hasReceivedWebSocketEvent = false;

                function showPunch(punch) {
                    window.clearTimeout(closeTimer);
                    modalElement.querySelector('[data-live-punch-name]').textContent = punch.employee_name || '-';

                    var directionElement = modalElement.querySelector('[data-live-punch-direction]');
                    directionElement.textContent = punch.direction || '-';
                    directionElement.className = punch.direction === 'OUT'
                        ? 'badge badge-danger'
                        : 'badge badge-success';

                    modalElement.querySelector('[data-live-punch-time]').textContent = punch.datetime || '-';
                    modalElement.querySelector('[data-live-punch-machine]').textContent =
                        'Machine: ' + (punch.machine_name || '—');
                    modalInstance.show();
                    closeTimer = window.setTimeout(function () {
                        modalInstance.hide();
                    }, 5000);
                }

                function showNextPunch() {
                    if (isPunchVisible || pendingPunches.length === 0) {
                        return;
                    }

                    isPunchVisible = true;
                    showPunch(pendingPunches.shift());
                }

                function showPunchOnce(punch, stream) {
                    var punchId = Number(punch.id);
                    var cursor = stream === 'processed' ? lastProcessedPunchId : lastPunchId;

                    if (!Number.isFinite(punchId) || punchId <= cursor) {
                        return;
                    }

                    if (stream === 'processed') {
                        lastProcessedPunchId = punchId;
                    } else {
                        lastPunchId = punchId;
                    }
                    pendingPunches.push(punch);
                    showNextPunch();
                }

                function fetchNextPunch(stream) {
                    var url = new URL(pollUrl, window.location.origin);
                    var cursor = stream === 'processed' ? lastProcessedPunchId : lastPunchId;
                    url.searchParams.set('stream', stream);
                    url.searchParams.set('after_id', String(cursor));

                    return fetch(url.toString(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Live punch request failed with status ' + response.status);
                            }

                            return response.json();
                        })
                        .then(function (data) {
                            pollErrorLogged = false;

                            if (!data.enabled) {
                                stopFallbackPolling();
                                stopReconciliationPolling();
                                return null;
                            }

                            if (!data.punch) {
                                var cursor = Number(data.cursor);
                                var currentCursor = stream === 'processed' ? lastProcessedPunchId : lastPunchId;
                                if (Number.isFinite(cursor) && cursor > currentCursor) {
                                    if (stream === 'processed') {
                                        lastProcessedPunchId = cursor;
                                    } else {
                                        lastPunchId = cursor;
                                    }
                                }
                                return null;
                            }

                            var punchId = Number(data.punch.id);
                            if (!Number.isFinite(punchId)) {
                                throw new Error('Live punch response contained an invalid punch ID.');
                            }

                            showPunchOnce(data.punch, stream);

                            return fetchNextPunch(stream);
                        });
                }

                function pollLivePunch(stream) {
                    if (pollPromises[stream] || !pollUrl) {
                        return;
                    }

                    pollPromises[stream] = fetchNextPunch(stream)
                        .catch(function (error) {
                            if (!pollErrorLogged) {
                                console.error('Unable to check for live punches.', error);
                                pollErrorLogged = true;
                            }
                        })
                        .finally(function () {
                            pollPromises[stream] = null;
                        });
                }

                function startFallbackPolling() {
                    if (pollTimer === null) {
                        pollTimer = window.setInterval(function () {
                            if (livePunchEnabled) {
                                pollLivePunch('live');
                            }
                            if (processedPunchEnabled) {
                                pollLivePunch('processed');
                            }
                        }, 5000);
                        if (livePunchEnabled) {
                            pollLivePunch('live');
                        }
                        if (processedPunchEnabled) {
                            pollLivePunch('processed');
                        }
                    }
                }

                function scheduleFallbackPolling() {
                    if (pollTimer === null && connectionTimeout === null) {
                        connectionTimeout = window.setTimeout(function () {
                            connectionTimeout = null;
                            startFallbackPolling();
                        }, 5000);
                    }
                }

                function stopFallbackPolling() {
                    window.clearTimeout(connectionTimeout);
                    connectionTimeout = null;

                    if (pollTimer !== null) {
                        window.clearInterval(pollTimer);
                        pollTimer = null;
                    }
                }

                function startReconciliationPolling() {
                    if (reconciliationTimer === null) {
                        reconciliationTimer = window.setInterval(function () {
                            pollLivePunch('live');
                        }, 1000);
                    }
                }

                function stopReconciliationPolling() {
                    if (reconciliationTimer !== null) {
                        window.clearInterval(reconciliationTimer);
                        reconciliationTimer = null;
                    }
                }

                if (processedPunchEnabled) {
                    window.setInterval(function () {
                        pollLivePunch('processed');
                    }, 1000);
                    pollLivePunch('processed');
                }

                modalElement.addEventListener('hidden.bs.modal', function () {
                    window.clearTimeout(closeTimer);
                    isPunchVisible = false;
                    showNextPunch();
                });

                if (!livePunchEnabled) {
                    return;
                }

                if (!window.Echo || !channelName) {
                    console.error('Live punch WebSocket is unavailable: Reverb is not configured or the channel is missing.');
                    startFallbackPolling();
                } else {
                    window.Echo.private(channelName)
                        .listen('.live-punch.received', function (event) {
                            if (event.punch) {
                                hasReceivedWebSocketEvent = true;
                                showPunchOnce(event.punch, 'live');
                                stopReconciliationPolling();
                            }
                        })
                        .subscribed(function () {
                            hasSubscribed = true;
                            stopFallbackPolling();
                            pollLivePunch('live');
                            if (!hasReceivedWebSocketEvent) {
                                startReconciliationPolling();
                            }
                        })
                        .error(function (error) {
                            stopReconciliationPolling();
                            console.error('Unable to subscribe to live punch updates.', error);
                            scheduleFallbackPolling();
                        });

                    var connection = window.Echo.connector.pusher?.connection;
                    if (connection) {
                        connection.bind('state_change', function (states) {
                            if (states.current !== 'connected' && hasSubscribed) {
                                stopReconciliationPolling();
                                scheduleFallbackPolling();
                            }
                        });
                    }

                    scheduleFallbackPolling();
                }
            });
        </script>
    @endpush

@endsection
