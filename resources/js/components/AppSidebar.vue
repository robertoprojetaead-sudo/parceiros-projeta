<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Award,
    CalendarDays,
    ChartColumn,
    GraduationCap,
    Handshake,
    LayoutGrid,
    Layers,
    UserCog,
    Users,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import type { NavGroup } from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as catalogsIndex } from '@/routes/catalogs';
import { index as certificatesIndex } from '@/routes/certificates';
import { index as chargesIndex } from '@/routes/charges';
import { index as classesIndex } from '@/routes/classes';
import { index as coursesIndex } from '@/routes/courses';
import { index as partnersIndex } from '@/routes/partners';
import { index as reportsIndex } from '@/routes/reports';
import { index as studentsIndex } from '@/routes/students';
import { index as usersIndex } from '@/routes/users';
import type { NavItem } from '@/types';

const page = usePage();
const permissions = computed(() => page.props.auth.permissions);

const navGroups = computed<NavGroup[]>(() => {
    const groups: NavGroup[] = [
        {
            items: [
                {
                    title: 'Dashboard',
                    href: dashboard(),
                    icon: LayoutGrid,
                },
            ],
        },
    ];

    const cadastros: NavItem[] = [];

    if (permissions.value.includes('partners.view')) {
        cadastros.push({
            title: 'Parceiros',
            href: partnersIndex(),
            icon: Handshake,
        });
    }

    if (permissions.value.includes('courses.view')) {
        cadastros.push({
            title: 'Cursos',
            href: coursesIndex(),
            icon: GraduationCap,
        });
        cadastros.push({
            title: 'Catálogos',
            href: catalogsIndex(),
            icon: Layers,
        });
    }

    if (permissions.value.includes('classes.view')) {
        cadastros.push({
            title: 'Turmas',
            href: classesIndex(),
            icon: CalendarDays,
        });
    }

    if (permissions.value.includes('students.view')) {
        cadastros.push({
            title: 'Alunos',
            href: studentsIndex(),
            icon: Users,
        });
    }

    if (cadastros.length > 0) {
        groups.push({ label: 'Cadastros', items: cadastros });
    }

    const financeiro: NavItem[] = [];

    if (permissions.value.includes('charges.view')) {
        financeiro.push({
            title: 'Cobranças',
            href: chargesIndex(),
            icon: Wallet,
        });
        financeiro.push({
            title: 'Relatórios',
            href: reportsIndex(),
            icon: ChartColumn,
        });
    }

    if (financeiro.length > 0) {
        groups.push({ label: 'Financeiro', items: financeiro });
    }

    if (permissions.value.includes('certificates.view')) {
        groups.push({
            label: 'Certificação',
            items: [
                {
                    title: 'Certificados',
                    href: certificatesIndex(),
                    icon: Award,
                },
            ],
        });
    }

    if (permissions.value.includes('users.manage')) {
        groups.push({
            label: 'Administração',
            items: [
                {
                    title: 'Usuários',
                    href: usersIndex(),
                    icon: UserCog,
                },
            ],
        });
    }

    return groups;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :groups="navGroups" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
