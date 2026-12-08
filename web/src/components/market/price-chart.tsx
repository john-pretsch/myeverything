"use client";

import { useState } from "react";
import type { StockChart } from "@/lib/market-types";

const WIDTH = 640;
const HEIGHT = 240;
const PAD = { top: 10, right: 8, bottom: 22, left: 8 };

function formatDate(t: number, range: StockChart["range"]): string {
  const date = new Date(t * 1000);
  if (range === "1d") {
    return date.toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });
  }
  if (range === "5d") {
    return date.toLocaleString([], {
      month: "short",
      day: "numeric",
      hour: "numeric",
      minute: "2-digit",
    });
  }
  return date.toLocaleDateString([], {
    year: range === "1mo" || range === "3mo" ? undefined : "numeric",
    month: "short",
    day: "numeric",
  });
}

function formatValue(value: number): string {
  const places = Math.abs(value) < 10 ? 4 : 2;
  return value.toLocaleString("en-US", {
    minimumFractionDigits: places,
    maximumFractionDigits: places,
  });
}

export function PriceChart({ chart }: { chart: StockChart }) {
  const [hover, setHover] = useState<number | null>(null);
  const { points } = chart;
  const candles = chart.range === "1d" || chart.range === "5d";

  const min = Math.min(...points.map((p) => (candles ? p.l : p.c)));
  const max = Math.max(...points.map((p) => (candles ? p.h : p.c)));
  const span = max - min || 1;
  const innerW = WIDTH - PAD.left - PAD.right;
  const innerH = HEIGHT - PAD.top - PAD.bottom;

  // Candles sit in equal-width slots so the first/last bodies stay inside the plot.
  const slot = innerW / points.length;
  const x = (i: number) =>
    candles
      ? PAD.left + slot * (i + 0.5)
      : PAD.left +
        (points.length === 1 ? 0 : (i / (points.length - 1)) * innerW);
  const y = (c: number) => PAD.top + (1 - (c - min) / span) * innerH;

  const path = points
    .map(
      (p, i) => `${i === 0 ? "M" : "L"}${x(i).toFixed(1)},${y(p.c).toFixed(1)}`,
    )
    .join(" ");

  const first = points[0];
  const last = points[points.length - 1];
  const up = last.c >= first.c;
  const stroke = up ? "#16a34a" : "#dc2626";
  const active = hover !== null ? points[hover] : last;
  const changePct = ((active.c - first.c) / first.c) * 100;

  function handleMove(event: React.MouseEvent<SVGSVGElement>) {
    const rect = event.currentTarget.getBoundingClientRect();
    const ratio = (event.clientX - rect.left) / rect.width;
    const position = (ratio * WIDTH - PAD.left) / innerW;
    const index = candles
      ? Math.floor(position * points.length)
      : Math.round(position * (points.length - 1));
    setHover(Math.max(0, Math.min(points.length - 1, index)));
  }

  return (
    <div>
      <div className="mb-1 flex items-baseline justify-between text-sm">
        <span className="font-medium">
          {formatValue(active.c)}
          {chart.currency ? ` ${chart.currency}` : ""}
          <span
            className={`ml-2 text-xs ${up ? "text-green-600" : "text-red-600"}`}
          >
            {changePct > 0 ? "+" : ""}
            {changePct.toFixed(2)}%
          </span>
        </span>
        <span className="text-xs text-zinc-500">
          {candles && hover !== null && (
            <span className="mr-3">
              O {formatValue(active.o)} H {formatValue(active.h)} L{" "}
              {formatValue(active.l)} C {formatValue(active.c)}
            </span>
          )}
          {formatDate(active.t, chart.range)}
        </span>
      </div>
      <svg
        viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
        className="w-full"
        role="img"
        aria-label={`${chart.symbol} price chart`}
        onMouseMove={handleMove}
        onMouseLeave={() => setHover(null)}
      >
        {candles ? (
          points.map((p, i) => {
            const color = p.c >= p.o ? "#16a34a" : "#dc2626";
            const top = y(Math.max(p.o, p.c));
            const bodyHeight = Math.max(1, y(Math.min(p.o, p.c)) - top);
            const bodyWidth = Math.max(1, slot * 0.7);
            return (
              <g key={p.t}>
                <line
                  x1={x(i)}
                  x2={x(i)}
                  y1={y(p.h)}
                  y2={y(p.l)}
                  stroke={color}
                  strokeWidth="1"
                />
                <rect
                  x={x(i) - bodyWidth / 2}
                  y={top}
                  width={bodyWidth}
                  height={bodyHeight}
                  fill={color}
                />
              </g>
            );
          })
        ) : (
          <path d={path} fill="none" stroke={stroke} strokeWidth="1.5" />
        )}
        <text
          x={PAD.left}
          y={HEIGHT - 6}
          fontSize="10"
          fill="currentColor"
          opacity="0.5"
        >
          {formatDate(first.t, chart.range)}
        </text>
        <text
          x={WIDTH - PAD.right}
          y={HEIGHT - 6}
          fontSize="10"
          fill="currentColor"
          opacity="0.5"
          textAnchor="end"
        >
          {formatDate(last.t, chart.range)}
        </text>
        <text
          x={PAD.left}
          y={PAD.top + 8}
          fontSize="10"
          fill="currentColor"
          opacity="0.5"
        >
          High {formatValue(max)}
        </text>
        <text
          x={PAD.left}
          y={PAD.top + innerH - 4}
          fontSize="10"
          fill="currentColor"
          opacity="0.5"
        >
          Low {formatValue(min)}
        </text>
        {hover !== null && (
          <>
            <line
              x1={x(hover)}
              x2={x(hover)}
              y1={PAD.top}
              y2={PAD.top + innerH}
              stroke="currentColor"
              opacity="0.25"
            />
            {!candles && (
              <circle
                cx={x(hover)}
                cy={y(points[hover].c)}
                r="3.5"
                fill={stroke}
              />
            )}
          </>
        )}
      </svg>
    </div>
  );
}
