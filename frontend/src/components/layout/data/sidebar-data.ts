import {
  LayoutDashboard,
  Users,
  ShieldCheck,
  Settings,
  UserCog,
  Shield,
  Landmark,
  History,
  Sliders,
  Database,
  Building2,
  Images,
  CalendarRange,
  Target,
  ShieldAlert,
  FolderTree,
  FileSpreadsheet,
  GitFork,
  FolderKanban,
  UserCheck,
  ClipboardCheck,
  ListOrdered,
  ShieldEllipsis,
  Activity,
  Radio,
  Eye,
  AlertOctagon,
  FileSearch,
  ListChecks,
} from 'lucide-react'
import { type SidebarData } from '../types'

export const sidebarData: SidebarData = {
  user: {
    name: 'Superadmin',
    email: 'superadmin@pemda.go.id',
    avatar: '',
  },
  teams: [
    {
      name: 'Aplikasi ManRis',
      logo: Landmark,
      plan: 'Manajemen Risiko PEMDA',
    },
  ],
  navGroups: [
    {
      title: 'Menu Utama',
      items: [
        {
          title: 'Dashboard',
          url: '/',
          icon: LayoutDashboard,
        },
        {
          title: 'Perangkat Daerah',
          url: '/opd',
          icon: Building2,
          requiredPermission: 'opd.view',
        },
        {
          title: 'Manajemen Pegawai',
          url: '/pegawai',
          icon: Users,
          requiredPermission: 'pegawai.view',
        },
        {
          title: 'Manajemen Hak Akses',
          url: '/roles',
          icon: ShieldCheck,
          requiredPermission: 'roles.view',
        },
        {
          title: 'Manajemen Users',
          url: '/users',
          icon: UserCog,
          requiredPermission: 'users.view',
        },
      ],
    },
    {
      title: 'Perencanaan Kinerja',
      items: [
        {
          title: 'Data Master',
          url: '/master-data',
          icon: Database,
          requiredPermission: 'master.view',
        },
        {
          title: 'Periode Penilaian',
          url: '/perencanaan/periode',
          icon: CalendarRange,
          requiredPermission: 'periode.view',
        },
        {
          title: 'Tujuan, Sasaran & Indikator',
          url: '/perencanaan/tujuan',
          icon: Target,
          requiredPermission: 'tujuan.view',
        },
      ],
    },
    {
      title: 'Survei',
      items: [
        {
          title: '1A. CEE',
          url: '/survei/cee',
          icon: ClipboardCheck,
          requiredPermission: 'survei_1a.view',
          requiresOpd: true,
        },
        {
          title: '1B. Kelemahan',
          url: '/survei/kelemahan',
          icon: AlertOctagon,
          requiredPermission: 'survei_1b.view',
          requiresOpd: true,
        },
        {
          title: '1C. Simpulan',
          url: '/survei/simpulan',
          icon: ListChecks,
          requiredPermission: 'survei_1c.view',
          requiresOpd: true,
        },
      ],
    },
    {
      title: 'Pengawasan & Review',
      items: [
        {
          title: 'Penugasan Evaluator',
          url: '/pengawasan/penugasan-evaluator',
          icon: UserCheck,
          requiredPermission: 'penugasan_evaluator.view',
        },
        {
          title: 'Review Risiko',
          url: '/pengawasan/review-risiko',
          icon: ClipboardCheck,
          requiredPermission: 'review_risiko.view',
        },
      ],
    },
    {
      title: 'Pengelolaan Risiko',
      items: [
        {
          title: 'Konteks Strategis (2B)',
          url: '/risiko/konteks-strategis',
          icon: ShieldAlert,
          requiredPermission: 'konteks_risiko.view',
        },
        {
          title: 'Konteks Operasional (2C)',
          url: '/risiko/konteks-operasional',
          icon: FolderTree,
          requiredPermission: 'konteks_operasional.view',
        },
        {
          title: 'Identifikasi OPD (3B)',
          url: '/risiko/identifikasi-opd',
          icon: Building2,
          requiredPermission: 'identifikasi_risiko_opd.view',
        },
        {
          title: 'Identifikasi Operasional (3C)',
          url: '/risiko/identifikasi-operasional',
          icon: FolderKanban,
          requiredPermission: 'identifikasi_risiko_opd_operasional.view',
        },
        {
          title: 'Root Cause Analysis (RCA)',
          url: '/risiko/rca',
          icon: GitFork,
          requiredPermission: 'rca.view',
        },
        {
          title: 'Analisis Risiko (4)',
          url: '/risiko/analisis-risiko',
          icon: ClipboardCheck,
          requiredPermission: 'identifikasi_risiko_opd.view',
        },
        {
          title: 'Risiko Prioritas (5)',
          url: '/risiko/risiko-prioritas',
          icon: ListOrdered,
          requiredPermission: 'identifikasi_risiko_opd.view',
        },
        {
          title: 'Tindak Pengendalian (6)',
          url: '/risiko/tindak-pengendalian',
          icon: ShieldEllipsis,
          requiredPermission: 'identifikasi_risiko_opd.view',
        },
        {
          title: 'Peta Risiko (7)',
          url: '/risiko/peta-risiko',
          icon: Activity,
          requiredPermission: 'identifikasi_risiko_opd.view',
        },
        {
          title: 'Komunikasi Pengendalian (8)',
          url: '/risiko/komunikasi-pengendalian',
          icon: Radio,
          requiredPermission: 'identifikasi_risiko_opd.view',
        },
        {
          title: 'Risiko Kecurangan (FRA)',
          url: '/risiko/fra',
          icon: FileSearch,
          requiredPermission: 'identifikasi_risiko_opd.view',
        },
      ],
    },
    {
      title: 'Pemantauan & Pengendalian',
      items: [
        {
          title: 'Pemantauan Pengendalian',
          url: '/pemantauan/pengendalian',
          icon: Eye,
          requiredPermission: 'pemantauan_pengendalian.view',
        },
        {
          title: 'Kejadian Risiko',
          url: '/pemantauan/kejadian-risiko',
          icon: AlertOctagon,
          requiredPermission: 'kejadian_risiko.view',
        },
      ],
    },
    {
      title: 'Pelaporan & Dokumen',
      items: [
        {
          title: 'Laporan Risiko OPD',
          url: '/laporan',
          icon: FileSpreadsheet,
          requiredPermission: 'laporan.view',
        },
        {
          title: 'Laporan IKU',
          url: '/laporan-iku',
          icon: ClipboardCheck,
          requiredPermission: 'laporan_iku.view',
        },
        {
          title: 'Laporan Risiko Seluruh OPD',
          url: '/laporan-risiko-seluruh-opd',
          icon: FileSpreadsheet,
          requiredPermission: 'laporan_risiko_pemda.view',
        },
        {
          title: 'Progres Pengerjaan OPD',
          url: '/progres-opd',
          icon: ListChecks,
          requiredPermission: 'progres_opd.view',
        },
      ],
    },
    {
      title: 'Keamanan & Sistem',
      items: [
        {
          title: 'Log Audit Keamanan',
          url: '/audit-logs',
          icon: History,
          requiredPermission: 'audit.view',
        },
      ],
    },
    {
      title: 'Manajemen Konten',
      items: [
        {
          title: 'Banner Login & Publik',
          url: '/content-management/banners',
          icon: Images,
          requiredPermission: 'content.view',
        },
      ],
    },
    {
      title: 'Pengaturan',
      items: [
        {
          title: 'Pengaturan Sistem',
          url: '/system-settings',
          icon: Sliders,
          requiredPermission: 'settings.view',
        },
        {
          title: 'Pengaturan Akun',
          icon: Settings,
          items: [
            {
              title: 'Profil Pengguna',
              url: '/settings',
              icon: UserCog,
            },
            {
              title: 'Keamanan Akun',
              url: '/settings/account',
              icon: Shield,
            },
          ],
        },
      ],
    },
  ],
}

