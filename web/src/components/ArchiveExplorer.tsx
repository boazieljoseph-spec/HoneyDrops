import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, errorMessage, type CalendarDay, type DevotionSummary } from '../api';
import { addDays, formatLong, isValidISO, monthMatrix, MONTHS, pad2, parseISO, todayISO, weekdayName } from '../date';
import { useLanguage } from '../language';
import { IconArrow, IconCalendar, IconCheck, IconChevronLeft, IconChevronRight } from './icons';

type Props = {
  showIntro?: boolean;
  onMonthChange?: (year: number, month: number) => void;
};

const WEEK_HEAD = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
const CHRISTMAS_2025 = '2025-12-25';

export function ArchiveExplorer({ showIntro = true, onMonthChange }: Props) {
  const navigate = useNavigate();
  const { language } = useLanguage();
  const today = todayISO();
  const start = parseISO(today);

  const [year, setYear] = useState(start.getFullYear());
  const [month, setMonth] = useState(start.getMonth() + 1);
  const [days, setDays] = useState<CalendarDay[]>([]);
  const [items, setItems] = useState<DevotionSummary[]>([]);
  const [selected, setSelected] = useState<string | null>(today);
  const [dateInput, setDateInput] = useState(today);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const requestId = useRef(0);

  const load = useCallback((y: number, m: number, lang: string) => {
    const id = ++requestId.current;
    setLoading(true);
    setError('');

    Promise.all([api.calendar(y, m, lang), api.month(y, m, lang)])
      .then(([calendarDays, list]) => {
        if (id !== requestId.current) return;
        setDays(calendarDays);
        setItems(list);
        setLoading(false);

        const prefix = `${y}-${pad2(m)}`;
        setSelected((previous) => {
          if (previous && previous.startsWith(prefix)) return previous;
          const todayIso = todayISO();

          if (todayIso.startsWith(prefix) && calendarDays.some((day) => day.date === todayIso && day.available)) {
            return todayIso;
          }

          const available = calendarDays.filter((day) => day.available);
          return available.length > 0 ? available[available.length - 1].date : null;
        });
      })
      .catch((err) => {
        if (id !== requestId.current) return;
        setLoading(false);
        setError(errorMessage(err));
      });
  }, []);

  useEffect(() => {
    load(year, month, language.code);
  }, [year, month, language.code, load]);

  useEffect(() => {
    onMonthChange?.(year, month);
  }, [year, month, onMonthChange]);

  const dayMap = useMemo(() => {
    const map: Record<string, CalendarDay> = {};
    days.forEach((day) => {
      map[day.date] = day;
    });
    return map;
  }, [days]);

  const selectedItem = selected ? items.find((item) => item.date === selected) : undefined;
  const cells = monthMatrix(year, month);

  const shiftMonth = (delta: number) => {
    let nextMonth = month + delta;
    let nextYear = year;

    if (nextMonth < 1) {
      nextMonth = 12;
      nextYear -= 1;
    } else if (nextMonth > 12) {
      nextMonth = 1;
      nextYear += 1;
    }

    setYear(nextYear);
    setMonth(nextMonth);
  };

  const jumpTo = (iso: string) => {
    if (!isValidISO(iso)) return;
    const date = parseISO(iso);
    const y = date.getFullYear();
    const m = date.getMonth() + 1;
    setDateInput(iso);
    setSelected(iso);

    if (y !== year || m !== month) {
      setYear(y);
      setMonth(m);
    }
  };

  const calendar = (
    <div className="calendar-card">
      <div className="calendar-card__head">
        <button type="button" className="icon-btn" aria-label="Previous month" onClick={() => shiftMonth(-1)}>
          <IconChevronLeft size={16} />
        </button>
        <div className="calendar-card__title">
          <span>ARCHIVE CALENDAR</span>
          <strong>
            {MONTHS[month - 1]} {year}
          </strong>
        </div>
        <button type="button" className="icon-btn" aria-label="Next month" onClick={() => shiftMonth(1)}>
          <IconChevronRight size={16} />
        </button>
      </div>

      <div className="calendar-grid calendar-grid--head" aria-hidden="true">
        {WEEK_HEAD.map((label) => (
          <span key={label}>{label}</span>
        ))}
      </div>

      <div className={`calendar-grid ${loading ? 'is-loading' : ''}`}>
        {cells.map((cell, index) => {
          if (!cell.iso) {
            return <span key={`empty-${index}`} className="calendar-day calendar-day--empty" />;
          }

          const info = dayMap[cell.iso];
          const available = Boolean(info?.available);
          const native = Boolean(info?.native);
          const classes = [
            'calendar-day',
            available ? 'is-available' : 'is-empty',
            cell.iso === selected ? 'is-selected' : '',
            cell.iso === today ? 'is-today' : '',
            available && !native ? 'is-fallback' : '',
          ]
            .filter(Boolean)
            .join(' ');

          return (
            <button
              key={cell.iso}
              type="button"
              className={classes}
              disabled={!available}
              aria-label={`${formatLong(cell.iso)}${available ? '' : ' — no devotion'}`}
              aria-pressed={cell.iso === selected}
              onClick={() => jumpTo(cell.iso as string)}
            >
              <span>{cell.day}</span>
              {available && <i className="calendar-day__dot" aria-hidden="true" />}
            </button>
          );
        })}
      </div>

      {error && <p className="form-error">{error}</p>}

      <div className="calendar-card__selected">
        {selectedItem ? (
          <>
            <div className="calendar-card__day">
              <strong>{parseISO(selectedItem.date).getDate()}</strong>
              <span>{weekdayName(selectedItem.date).slice(0, 3).toUpperCase()}</span>
            </div>
            <div className="calendar-card__info">
              <span>SELECTED · {weekdayName(selectedItem.date).toUpperCase()}</span>
              <strong>{selectedItem.title}</strong>
              <small>
                {selectedItem.read_reference}
                {selectedItem.is_fallback ? ' · English' : ''}
              </small>
            </div>
            <button
              type="button"
              className="icon-btn icon-btn--dark"
              aria-label="Open this devotion"
              onClick={() => navigate(`/devotions/${selectedItem.date}`)}
            >
              <IconArrow size={16} />
            </button>
          </>
        ) : (
          <div className="calendar-card__info">
            <span>NO DEVOTION SELECTED</span>
            <strong>
              {loading
                ? 'Loading…'
                : selected
                  ? 'No devotion is published for this date.'
                  : 'Pick a day with a dot to preview it.'}
            </strong>
          </div>
        )}
      </div>
    </div>
  );

  if (!showIntro) {
    return <div className="archive-explorer archive-explorer--calendar-only">{calendar}</div>;
  }

  const quickChips = [
    { label: 'Today', action: () => jumpTo(today) },
    { label: 'Last week', action: () => jumpTo(addDays(today, -7)) },
    { label: 'This month', action: () => navigate('/devotions') },
    { label: 'Christmas 2025', action: () => jumpTo(CHRISTMAS_2025) },
  ];

  return (
    <div className="archive-explorer">
      <div className="archive-explorer__left">
        <p className="eyebrow eyebrow--gold">THE ARCHIVE · 2019 — 2026</p>
        <h2 className="section-title section-title--light">
          Some days need a word <em>you missed.</em>
        </h2>
        <p className="section-lead section-lead--light">
          Search more than 2,900 devotions by date, or browse month by month. Every reading since January 2019 is here —
          free to revisit, save and share.
        </p>

        <div className="archive-search">
          <label className="date-field">
            <IconCalendar size={17} />
            <input
              type="date"
              value={dateInput}
              min="2019-01-01"
              aria-label="Pick a date"
              onChange={(event) => {
                setDateInput(event.target.value);
                if (isValidISO(event.target.value)) {
                  jumpTo(event.target.value);
                }
              }}
            />
          </label>
          <button
            type="button"
            className="btn btn--gold"
            onClick={() => {
              if (isValidISO(dateInput)) {
                jumpTo(dateInput);
                navigate(`/devotions/${dateInput}`);
              }
            }}
          >
            Find devotion <IconArrow size={16} />
          </button>
        </div>

        <div className="chip-row">
          <span className="chip-row__label">TRY</span>
          {quickChips.map((chip) => (
            <button key={chip.label} type="button" className="chip" onClick={chip.action}>
              {chip.label}
            </button>
          ))}
        </div>

        <p className="archive-note">
          <IconCheck size={15} /> Every date from 1 January 2019 is available.
        </p>
      </div>

      <div className="archive-explorer__right">{calendar}</div>
    </div>
  );
}
