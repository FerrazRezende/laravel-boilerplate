<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { __ } from '@/composables/useLang';
import { ref, onMounted, onUnmounted } from 'vue';
import { useToast } from 'vue-toastification';
import { useServerError } from '@/composables/useServerError';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Eye,
    User,
    Trash2,
    Plus,
    Search,
    Mail,
    Copy,
} from '@lucide/vue';
import axios from 'axios';
import Pagination from '@/components/Pagination.vue';
import UserAvatarWithStatus from '@modules/Presence/resources/assets/js/components/UserAvatarWithStatus.vue';
import { useEchoChannels } from '@modules/Presence/resources/assets/js/composables/useEchoChannels';
import { onlineUserIds } from '@modules/Presence/resources/assets/js/composables/useOnlinePresence';
import type { UserStatusChangedEvent, UserStatus } from '@modules/Presence/resources/assets/js/types/user-status';

interface Role {
    id: number;
    name: string;
}

interface User {
    id: string;
    name: string;
    email: string;
    avatar?: string;
    bio?: string | null;
    is_admin: boolean;
    active: boolean;
    roles?: string[];
    password_changed_at: string | null;
    created_at: string;
    status?: UserStatus;
}

interface PaginatedUsers {
    data: User[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
}

interface Props {
    users?: PaginatedUsers;
    allRoles?: Role[];
    filters?: { search: string | null };
    can: { create: boolean; update: boolean; delete: boolean; assignAccess: boolean };
}

const props = defineProps<Props>();

const toast = useToast();
const errorMessage = useServerError();
const search = ref(props.filters?.search || '');
const showCreateDialog = ref(false);
const showImpersonateDialog = ref(false);
const showDeactivateDialog = ref(false);
const selectedUserId = ref<string | null>(null);
const selectedUserName = ref('');

// Local reactive status map for real-time updates
const userStatuses = ref<Record<string, UserStatus>>({});

// Initialize statuses from props
props.users?.data.forEach(user => {
    if (user.status) {
        userStatuses.value[user.id] = user.status;
    }
});

const findUser = (userId: string): User | undefined =>
    props.users?.data.find(user => user.id === userId);

// WebSocket connection for real-time status updates
const { connect, listenToPresenceChannel } = useEchoChannels();

let stopListeningToPresence: (() => void) | null = null;

// Connect to WebSocket and listen for status updates
onMounted(async () => {
    try {
        await connect();

        // Listen to global presence channel for explicit status changes
        stopListeningToPresence = listenToPresenceChannel((event: UserStatusChangedEvent) => {
            const userId = event.user_id;
            if (userStatuses.value[userId] !== undefined) {
                userStatuses.value[userId] = event.status as UserStatus;
            }
        });
    } catch (error) {
        console.error('[Users/Index] Failed to connect to WebSocket:', error);
        // Non-blocking: continue without real-time updates
    }
});

onUnmounted(() => {
    stopListeningToPresence?.();
});

// Form state
const form = useForm({
    name: '',
    email: '',
    role_id: '' as number | string,
});

const formatDate = (date: string): string => {
    return new Date(date).toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

const searchUsers = (): void => {
    router.get(
        route('system.users.index'),
        { search: search.value || undefined },
        { preserveState: true, replace: true }
    );
};

const openCreateDialog = (): void => {
    // Check whether any roles exist
    if (!props.allRoles || props.allRoles.length === 0) {
        toast.error(__('It is not possible to create a user without roles, create a role first'));
        return;
    }
    form.reset();
    form.clearErrors();
    showCreateDialog.value = true;
};

const createUser = (): void => {
    // Only people who may grant access choose a role; the server rejects the field for everyone else.
    if (props.can.assignAccess && !form.role_id) {
        toast.error(__('Select a role for the user'));
        return;
    }

    form.transform((data) => ({
        name: data.name,
        email: data.email,
        ...(props.can.assignAccess ? { role_id: Number(data.role_id) } : {}),
    })).post(route('system.users.store'), {
        onSuccess: () => {
            showCreateDialog.value = false;
            form.reset();
            toast.success(__('User created successfully'));
        },
        onError: (errors) => {
            toast.error(errorMessage(errors, __('Error creating user. Please try again.')));
        },
    });
};

const impersonate = (userId: string): void => {
    const user = findUser(userId);
    if (user) {
        selectedUserName.value = user.name;
        selectedUserId.value = userId;
        showImpersonateDialog.value = true;
    }
};

const confirmImpersonate = (): void => {
    if (selectedUserId.value === null) return;

    router.post(route('system.users.impersonate.start', selectedUserId.value), {}, {
        onSuccess: () => {
            showImpersonateDialog.value = false;
            selectedUserId.value = null;
            selectedUserName.value = '';
        },
        onError: (errors) => {
            toast.error(errorMessage(errors, __('Could not impersonate this user.')));
        },
    });
};

const deactivateUser = (userId: string): void => {
    const user = findUser(userId);
    if (user) {
        selectedUserName.value = user.name;
        selectedUserId.value = userId;
        showDeactivateDialog.value = true;
    }
};

const sendingInvitation = ref<string | null>(null);

const copyInvitation = async (user: User, send: boolean): Promise<void> => {
    if (sendingInvitation.value !== null) {
        return;
    }

    sendingInvitation.value = user.id;

    try {
        const { data } = await axios.post(route('system.users.invitation', user.id), { send });
        await navigator.clipboard.writeText(data.url);
        toast.success(send ? __('Invitation re-sent and link copied') : __('Invitation link copied'));
    } catch {
        toast.error(__('Error sending invitation. Please try again.'));
    } finally {
        sendingInvitation.value = null;
    }
};

const confirmDeactivate = (): void => {
    if (selectedUserId.value !== null) {
        router.delete(route('system.users.destroy', selectedUserId.value), {
            onSuccess: () => {
                showDeactivateDialog.value = false;
                selectedUserId.value = null;
                selectedUserName.value = '';
                toast.success(__('User deactivated successfully'));
            },
            onError: (errors) => {
                toast.error(errorMessage(errors, __('Error deactivating user. Please try again.')));
            },
        });
    }
};

/**
 * A user not present in the live 'online-users' presence channel is offline,
 * full stop — regardless of what status they last explicitly chose before
 * disconnecting. Only for someone actually connected does their chosen status
 * (online/away/busy) matter.
 */
const getUserStatus = (userId: string): UserStatus => {
    if (!onlineUserIds.has(String(userId))) {
        return 'offline';
    }

    return userStatuses.value[userId] || 'online';
};
</script>

<template>
    <Head :title="__('Users')" />

    <AuthenticatedLayout :auth="$page.props.auth">
        <template #header>
            <h2 class="text-2xl font-semibold text-foreground">
                {{ __('Users') }}
            </h2>
            <p class="text-sm text-muted-foreground mt-1">
                {{ __('Manage system users') }}
            </p>
        </template>

        <div class="space-y-4">
            <div class="flex items-center gap-4">
                <div class="relative flex-1 max-w-sm">
                    <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground" />
                    <Input
                        v-model="search"
                        type="search"
                        :placeholder="__('Search users...')"
                        class="pl-9"
                        @keyup.enter="searchUsers"
                    />
                </div>
                <Button v-if="can.create" @click="openCreateDialog">
                    <Plus class="w-4 h-4 mr-2" />
                    {{ __('New User') }}
                </Button>
            </div>

            <div class="bg-card shadow-sm rounded-lg border border-border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-[50px]">{{ __('Avatar') }}</TableHead>
                        <TableHead>{{ __('Name') }}</TableHead>
                        <TableHead>{{ __('Email') }}</TableHead>
                        <TableHead>{{ __('Roles') }}</TableHead>
                        <TableHead class="w-[120px]">{{ __('Presence') }}</TableHead>
                        <TableHead class="w-[100px]">{{ __('Status') }}</TableHead>
                        <TableHead class="w-[200px]">{{ __('Actions') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="user in (users?.data ?? [])"
                        :key="user.id"
                    >
                        <TableCell>
                            <UserAvatarWithStatus
                                :user-id="user.id"
                                :user-name="user.name"
                                :avatar-url="user.avatar"
                                :status="getUserStatus(user.id)"
                                :clickable="false"
                                size="sm"
                            />
                        </TableCell>
                        <TableCell class="max-w-[180px] truncate font-medium">
                            <Link :href="route('system.users.show', user.id)" class="hover:underline">
                                {{ user.name }}
                            </Link>
                        </TableCell>
                        <TableCell class="max-w-[220px] truncate text-muted-foreground">
                            {{ user.email }}
                        </TableCell>
                        <TableCell>
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-if="user.is_admin"
                                    variant="default"
                                    class="bg-primary"
                                >
                                    Admin
                                </Badge>
                                <Badge
                                    v-for="role in user.roles"
                                    :key="role"
                                    variant="secondary"
                                >
                                    {{ role }}
                                </Badge>
                                <span
                                    v-if="!user.is_admin && (!user.roles || user.roles.length === 0)"
                                    class="text-muted-foreground text-sm"
                                >
                                    -
                                </span>
                            </div>
                        </TableCell>
                        <TableCell>
                            <Badge
                                variant="outline"
                                class="text-xs"
                            >
                                {{ getUserStatus(user.id) === 'online' ? __('Online') : getUserStatus(user.id) === 'away' ? __('Away') : getUserStatus(user.id) === 'busy' ? __('Busy') : __('Offline') }}
                            </Badge>
                        </TableCell>
                        <TableCell>
                            <Badge
                                :variant="user.active ? 'default' : 'outline'"
                                :class="user.active ? 'bg-green-600' : 'text-muted-foreground'"
                            >
                                {{ user.active ? __('Active') : __('Inactive') }}
                            </Badge>
                        </TableCell>
                        <TableCell>
                            <div class="flex items-center gap-1">
                                <Link :href="route('system.users.show', user.id)">
                                    <Button variant="ghost" size="icon" :title="__('View profile')" :aria-label="__('View profile')">
                                        <Eye class="w-4 h-4" />
                                    </Button>
                                </Link>
                                <Button
                                    v-if="$page.props.auth.user.is_admin && !user.is_admin && user.active"
                                    variant="ghost"
                                    size="icon"
                                    :title="__('Impersonate')" :aria-label="__('Impersonate')"
                                    @click="impersonate(user.id)"
                                >
                                    <User class="w-4 h-4" />
                                </Button>
                                <Button
                                    v-if="can.update"
                                    variant="ghost"
                                    size="icon"
                                    :disabled="sendingInvitation === user.id"
                                    :title="__('Resend invitation')" :aria-label="__('Resend invitation')"
                                    @click="copyInvitation(user, true)"
                                >
                                    <Mail class="w-4 h-4" />
                                </Button>
                                <Button
                                    v-if="can.update"
                                    variant="ghost"
                                    size="icon"
                                    :disabled="sendingInvitation === user.id"
                                    :title="__('Copy invitation link')" :aria-label="__('Copy invitation link')"
                                    @click="copyInvitation(user, false)"
                                >
                                    <Copy class="w-4 h-4" />
                                </Button>
                                <Button
                                    v-if="can.delete && !user.is_admin"
                                    variant="ghost"
                                    size="icon"
                                    :title="__('Deactivate')" :aria-label="__('Deactivate')"
                                    @click="deactivateUser(user.id)"
                                >
                                    <Trash2 class="w-4 h-4 text-destructive" />
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            </div>

            <Pagination
                v-if="users"
                :links="users.links"
                :current-page="users.current_page"
                :last-page="users.last_page"
            />
        </div>

        <!-- Create User Dialog -->
        <Dialog v-model:open="showCreateDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ __('New User') }}</DialogTitle>
                    <DialogDescription>
                        {{ __('Create a new user. They will receive an email with a link to set their own password.') }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-4 py-4">
                    <div class="grid gap-2">
                        <label for="new-user-name" class="text-sm font-medium">{{ __('Name') }}</label>
                        <Input
                            id="new-user-name"
                            v-model="form.name"
                            :placeholder="__('User name')"
                            :aria-invalid="!!form.errors.name"
                            :aria-describedby="form.errors.name ? 'new-user-name-error' : undefined"
                        />
                        <p v-if="form.errors.name" id="new-user-name-error" role="alert" class="text-sm text-destructive">{{ form.errors.name }}</p>
                    </div>
                    <div class="grid gap-2">
                        <label for="new-user-email" class="text-sm font-medium">{{ __('Email') }}</label>
                        <Input
                            id="new-user-email"
                            v-model="form.email"
                            type="email"
                            :placeholder="__('email@example.com')"
                            :aria-invalid="!!form.errors.email"
                            :aria-describedby="form.errors.email ? 'new-user-email-error' : undefined"
                        />
                        <p v-if="form.errors.email" id="new-user-email-error" role="alert" class="text-sm text-destructive">{{ form.errors.email }}</p>
                    </div>
                    <div v-if="can.assignAccess" class="grid gap-2">
                        <label for="new-user-role" class="text-sm font-medium">{{ __('Role') }} *</label>
                        <Select v-model="form.role_id">
                            <SelectTrigger id="new-user-role">
                                <SelectValue :placeholder="__('Select a role')" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="role in allRoles"
                                    :key="role.id"
                                    :value="String(role.id)"
                                >
                                    {{ role.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="showCreateDialog = false">
                        {{ __('Cancel') }}
                    </Button>
                    <Button :disabled="form.processing" @click="createUser">{{ __('Create User') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Impersonate Confirmation Dialog -->
        <Dialog v-model:open="showImpersonateDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ __('Impersonate User') }}</DialogTitle>
                    <DialogDescription>
                        {{ __('Are you sure you want to login as :name?', { name: selectedUserName }) }}
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter>
                    <Button variant="outline" @click="showImpersonateDialog = false">
                        {{ __('Cancel') }}
                    </Button>
                    <Button @click="confirmImpersonate">{{ __('Confirm') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Deactivate Confirmation Dialog -->
        <Dialog v-model:open="showDeactivateDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ __('Deactivate User') }}</DialogTitle>
                    <DialogDescription>
                        {{ __('Are you sure you want to deactivate :name?', { name: selectedUserName }) }}
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter>
                    <Button variant="outline" @click="showDeactivateDialog = false">
                        {{ __('Cancel') }}
                    </Button>
                    <Button variant="destructive" @click="confirmDeactivate">{{ __('Deactivate') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AuthenticatedLayout>
</template>
