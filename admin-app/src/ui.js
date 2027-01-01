/**
 * Shared building blocks of the Bookalia admin, for add-ons.
 *
 * An add-on's screens use these through window.bookaliaAdminUI (see pro-admin-app/src/free.js),
 * so they share one copy with Free and look and behave the same. Free never imports add-ons.
 * Keep names stable: removing one breaks add-ons.
 */
import api from './api';
import Drawer, { Section } from './shell/Drawer';
import { Toolbar, HeaderActions } from './shell/PageHeader';
import { dateRange, inDates, useListState, sortBy, DATE_PRESETS, FilterSelect } from './shell/SearchBar';
import { Icon } from './icons';
import { tileFor, initials } from './screens';
import { useLoad, Select, Switch, Loading, LoadError, hit } from './screens/parts';
import { DAYS, defaultWeek, toWeek, toRows, weekOk, clock, hoursText } from './screens/locationHours';
import HoursEditor from './screens/HoursEditor';
import * as staffUI from './screens/staff/ui';
import { workDays } from './screens/staff/StaffCard';
import ShiftsDrawer from './screens/staff/ShiftsDrawer';
import * as serviceUI from './screens/services/parts';
import EmailEditor from './screens/EmailEditor';
import { avStyle, downloadFile } from './screens/customers/ui';
import BookingDetail from './screens/bookings/BookingDetail';
import { useBookingSetup, serviceOpts, dayLabel, fm, fmtDur, money, tint, toHm, toMin } from './screens/bookings/shared';
import { BlockText } from './screens/bookings/Calendar';
import { blockPlace, sideBySide } from './screens/bookings/lanes';
import EmptyState from './screens/EmptyState';
import Lia from './Lia';
import { FeatureIcon, FeatureGlyph } from './FeatureIcon';
import { rowOpen, Many, OpenBtn } from './table';
import { AddressInput, DetectTimezone } from './geo';
import CalendarFeeds from './screens/CalendarFeeds';
import GoogleAdvanced, { advancedPayload as googleAdvancedPayload, GoogleChanges } from './screens/GoogleAdvanced';
import { openExport, canExport } from './export/ExportDialog';
import AssistantCards from './screens/AssistantCards';

window.bookaliaAdminUI = Object.freeze( {
	api,
	AssistantCards,
	Drawer,
	Section,
	Toolbar,
	dateRange,
	inDates,
	useListState,
	sortBy,
	DATE_PRESETS,
	FilterSelect,
	serviceOpts,
	HeaderActions,
	Icon,
	tileFor,
	initials,
	useLoad,
	Select,
	Switch,
	Loading,
	LoadError,
	hit,
	DAYS,
	defaultWeek,
	toWeek,
	toRows,
	weekOk,
	clock,
	hoursText,
	HoursEditor,
	staffUI,
	workDays,
	ShiftsDrawer,
	serviceUI,
	EmailEditor,
	avStyle,
	downloadFile,
	BookingDetail,
	useBookingSetup,
	bookingUI: { BlockText, blockPlace, sideBySide, dayLabel, fm, fmtDur, money, tint, toHm, toMin },
	EmptyState,
	Lia,
	FeatureIcon,
	FeatureGlyph,
	rowOpen,
	Many,
	OpenBtn,
	AddressInput,
	DetectTimezone,
	GoogleAdvanced,
	googleAdvancedPayload,
	GoogleChanges,
	CalendarFeeds,
	openExport,
	canExport,
} );
