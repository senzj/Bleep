<script setup>
import { ref, computed, nextTick } from 'vue';
import LucideIcon from '../../../LucideIcons.vue';
import MentionSuggestions from '../../../components/MentionSuggestions.vue';
import { useMentionPicker } from '../../../composables/useMentionPicker';
import { filesFromDrop } from '../../../../media/drag-drop';

const MEDIA_ACCEPT = 'image/*,video/*,audio/*,.flac,.alac,.aac,.opus,.oga,.m4a,.aiff,.aif,.wma,.mkv,.mov,.m4v,.3gp';

const props = defineProps({
    bleepId: {
        type: [String, Number],
        required: true,
    },
    replyToCommentId: {
        type: [String, Number],
        default: null,
    },
    userAvatar: {
        type: String,
        default: '/images/avatar/default.jpg',
    },
    isAnonymousEnabled: {
        type: [Boolean, String],
        default: false,
    },
    submitLabel: {
        type: String,
        default: 'Send',
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const isAnonEnabled = computed(() => {
    if (typeof props.isAnonymousEnabled === 'string') {
        return props.isAnonymousEnabled === 'true' || props.isAnonymousEnabled === '1';
    }

    return Boolean(props.isAnonymousEnabled);
});

const userAvatarUrl = computed(() => {
    if (!props.userAvatar) return '/images/avatar/default.jpg';

    if (props.userAvatar.startsWith('http') || props.userAvatar.startsWith('/')) {
        return props.userAvatar;
    }

    return `/storage/${props.userAvatar}`;
});

const emit = defineEmits(['submitted', 'cancelled']);

const message = ref('');
const isAnonymous = ref(false);
const isNSFW = ref(false);
const selectedMedia = ref(null);
const isSubmitting = ref(false);
const uploadProgress = ref(0);
const charCount = computed(() => message.value.length);
const maxChars = props.compact ? 255 : 1000;
const textareaRef = ref(null);
const mentions = useMentionPicker({
    textareaRef,
    getValue: () => message.value,
    setValue: (value) => {
        message.value = value;
    },
});

const mediaPreview = computed(() => {
    if (!selectedMedia.value) return null;

    return {
        name: selectedMedia.value.name,
        type: selectedMedia.value.type,
        url: URL.createObjectURL(selectedMedia.value),
    };
});

const showMediaPreview = computed(() => {
    return mediaPreview.value && mediaPreview.value.url;
});

const isImageMedia = computed(() => {
    return mediaPreview.value?.type.startsWith('image/');
});

const isVideoMedia = computed(() => {
    return mediaPreview.value?.type.startsWith('video/');
});

const isAudioMedia = computed(() => {
    return mediaPreview.value?.type.startsWith('audio/');
});

const canSubmit = computed(() => {
    return (message.value.trim().length > 0 || selectedMedia.value) && !isSubmitting.value;
});

const autoGrow = (el) => {
    if (!el) return;

    const minHeight = parseInt(el.dataset.minHeight ?? 32, 10);

    el.style.height = 'auto';
    el.style.height = `${Math.max(el.scrollHeight, minHeight)}px`;
};

const handleTextareaInput = () => {
    mentions.detect();
    nextTick(() => {
        autoGrow(textareaRef.value);
    });
};

const handleMediaSelect = () => {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = MEDIA_ACCEPT;

    input.onchange = (e) => {
        const file = e.target.files?.[0];

        if (file) {
            selectedMedia.value = file;
        }
    };
    input.click();
};

// ── Drag and drop ─────────────────────────────────────────────────────────
const dragActive = ref(false);
let dragDepth = 0;

const isFileDrag = (event) => Array.from(event?.dataTransfer?.types || []).includes('Files');

const onDragEnter = (event) => {
    if (!isFileDrag(event) || isSubmitting.value) return;

    event.preventDefault();
    dragDepth += 1;
    dragActive.value = true;
};

const onDragOver = (event) => {
    if (!isFileDrag(event) || isSubmitting.value) return;

    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
    dragActive.value = true;
};

const onDragLeave = (event) => {
    if (!isFileDrag(event)) return;

    dragDepth = Math.max(0, dragDepth - 1);
    if (dragDepth === 0) dragActive.value = false;
};

const onDrop = (event) => {
    if (!isFileDrag(event)) return;

    event.preventDefault();
    dragDepth = 0;
    dragActive.value = false;

    const [file] = filesFromDrop(event, MEDIA_ACCEPT);
    if (file) selectedMedia.value = file;
};

const clearMedia = () => {
    if (mediaPreview.value?.url) {
        URL.revokeObjectURL(mediaPreview.value.url);
    }

    selectedMedia.value = null;
};

const handleSubmit = async () => {
    if (!canSubmit.value) return;

    const messageText = message.value.trim();
    if (!messageText && !selectedMedia.value) {
        return;
    }

    isSubmitting.value = true;
    uploadProgress.value = 0;
    try {
        const endpoint = props.replyToCommentId
        ? `/bleeps/comments/${props.replyToCommentId}/replies`
        : `/bleeps/comments/${props.bleepId}/post`;

        const formData = new FormData();
        if (messageText) formData.append('message', messageText);

        formData.append('is_anonymous', isAnonymous.value ? '1' : '0');
        formData.append('is_nsfw', isNSFW.value ? '1' : '0');

        if (selectedMedia.value) formData.append('media', selectedMedia.value);

        const data = await new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();

            xhr.open('POST', endpoint);
            xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]')?.content || '');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Accept', 'application/json');

            xhr.upload.onprogress = (event) => {
                if (event.lengthComputable) {
                uploadProgress.value = Math.round((event.loaded / event.total) * 100);
                }
            };

            xhr.onload = () => {
                if (xhr.status >= 200 && xhr.status < 300) {
                    try {
                        resolve(JSON.parse(xhr.responseText || '{}'));
                    } catch (error) {
                        reject(error);
                    }

                } else if (xhr.status === 401) {
                    window.location.href = '/login';
                } else {
                    reject(new Error('Failed to submit comment'));
                }
            };

            xhr.onerror = () => reject(new Error('Failed to submit comment'));
            xhr.send(formData);
        });

        // Clear form
        message.value = '';
        isAnonymous.value = false;
        isNSFW.value = false;
        clearMedia();
        mentions.close();

        if (textareaRef.value) {
            textareaRef.value.style.height = 'auto';
        }

        // Notify parent - handle both response formats
        // CommentsController returns { success: true, comment: {...} }
        // CommentsRepliesController returns {...} directly
        const comment = data.comment || data;

        window.playSendSound?.();
        emit('submitted', comment);

    } catch (error) {
        console.error('Error submitting comment:', error);
        alert('Failed to submit comment. Please try again.');

    } finally {
        isSubmitting.value = false;
        uploadProgress.value = 0;
    }
};

const handleCancel = () => {
    message.value = '';
    isAnonymous.value = false;
    isNSFW.value = false;
    clearMedia();
    mentions.close();
    emit('cancelled');
};
</script>

<template>
    <div
        class="comment-form relative"
        @dragenter="onDragEnter"
        @dragover="onDragOver"
        @dragleave="onDragLeave"
        @drop="onDrop"
    >
        <!-- Drop hint -->
        <div
            v-if="dragActive"
            class="pointer-events-none absolute inset-0 z-30 flex flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-primary bg-base-100/90 text-primary"
        >
            <LucideIcon name="upload-cloud" size="22" />
            <span class="text-xs font-semibold">Drag &amp; drop here to upload media</span>
        </div>

        <!-- Media Preview -->
        <div v-if="showMediaPreview" class="mb-1">
            <div class="inline-flex max-w-44 w-full relative rounded-xl overflow-hidden bg-base-200 shadow">
                <figure v-if="isImageMedia" class="w-full">
                    <img :src="mediaPreview.url" :alt="mediaPreview.name" class="w-full h-45 object-cover" />
                </figure>
              <video v-else-if="isVideoMedia" controls class="w-full h-45">
                    <source :src="mediaPreview.url" />
                </video>
              <audio v-else-if="isAudioMedia" controls class="w-full">
                <source :src="mediaPreview.url" />
              </audio>

                <button
                    type="button"
                    class="absolute top-2 right-2 btn btn-xs btn-circle btn-error text-white"
                    @click="clearMedia"
                >
                    <LucideIcon name="x" size="12" />
                </button>
            </div>
        </div>

        <form @submit.prevent="handleSubmit" class="flex flex-col gap-3">
            <!-- Textarea -->
            <div>
                <div class="relative">
                    <textarea
                        ref="textareaRef"
                        v-model="message"
                        :maxlength="maxChars"
                        rows="1"
                        :data-min-height="compact ? 32 : 48"
                        class="textarea textarea-bordered w-full resize-none text-sm leading-snug"
                        :class="{ 'min-h-9': compact, 'min-h-12': !compact }"
                        :placeholder="replyToCommentId ? 'Write a reply...' : 'Write a comment...'"
                        :disabled="isSubmitting"
                        @input="handleTextareaInput"
                        @keydown="mentions.onKeydown"
                        @blur="mentions.onBlur"
                    ></textarea>

                    <MentionSuggestions
                        :open="mentions.isOpen.value"
                        :suggestions="mentions.suggestions.value"
                        :highlighted="mentions.highlighted.value"
                        @choose="mentions.choose"
                    />
                </div>

                <div v-if="!compact" class="text-xs text-base-content/50 mt-1 text-right">
                    {{ charCount }}/{{ maxChars }}
                </div>
            </div>

            <!-- Controls Row -->
            <div class="flex items-end">

                <!-- Left -->
                <div class="flex items-center gap-2">
                    <!-- Media Button -->
                    <button
                        v-if="!compact"
                        type="button"
                        class="btn btn-secondary btn-sm"
                        :disabled="isSubmitting"
                        @click="handleMediaSelect"
                    >
                        <LucideIcon name="image" size="16" />
                        Media
                    </button>

                    <!-- Anonymous Toggle -->
                    <div v-if="isAnonymousEnabled" class="flex items-center gap-2 shrink-0">
                        <label class="relative inline-flex cursor-pointer">
                            <input v-model="isAnonymous" type="checkbox" class="sr-only" />

                            <div
                                class="w-15 h-9 rounded-full transition-all border"
                                :class="isAnonymous ? 'bg-primary/20 border-primary/50' : 'bg-base-300 border-base-300'"
                            ></div>

                            <div
                                class="absolute top-1 left-1 size-7 rounded-full transition-all duration-300 bg-base-100 flex items-center justify-center overflow-hidden"
                                :class="isAnonymous ? 'translate-x-6' : 'translate-x-0'"
                            >
                                <div
                                    class="absolute inset-0 rounded-full bg-cover bg-center transition-opacity duration-300"
                                    :class="isAnonymous ? 'opacity-0' : 'opacity-100'"
                                    :style="{ backgroundImage: `url('${userAvatarUrl}')` }"
                                ></div>
                                <LucideIcon
                                    name="hat-glasses"
                                    size="16"
                                    class="relative z-10 transition-opacity duration-300"
                                    :class="isAnonymous ? 'opacity-100 text-base-content/80' : 'opacity-0'"
                                />
                            </div>
                        </label>
                    </div>

                    <!-- NSFW Toggle -->
                    <label class="relative inline-flex cursor-pointer">
                        <input v-model="isNSFW" type="checkbox" class="sr-only" />

                        <div
                            class="w-15 h-9 rounded-full transition-all border"
                            :class="isNSFW ? 'bg-error/20 border-error/40' : 'bg-base-300 border-base-300'"
                        ></div>

                        <div
                            class="absolute top-1 left-1 size-7 rounded-full transition-all duration-300 flex items-center justify-center overflow-hidden"
                            :class="isNSFW ? 'translate-x-6 bg-error' : 'translate-x-0 bg-base-100'"
                        >
                            <LucideIcon
                                name="eye-off"
                                size="14"
                                class="absolute transition-opacity duration-300"
                                :class="isNSFW ? 'opacity-0' : 'opacity-100 text-base-content/40'"
                            />
                            <span
                                class="absolute font-bold leading-none text-[9px] text-white transition-opacity duration-300 select-none"
                                :class="isNSFW ? 'opacity-100' : 'opacity-0'"
                            >18+</span>
                        </div>
                    </label>
                </div>

                <!-- Right -->
                <div class="ml-auto">
                    <!-- Submit Button -->
                    <button
                        type="submit"
                        :disabled="!canSubmit"
                        class="btn btn-primary btn-sm ml-auto"
                    >
                        <LucideIcon name="send" size="16" />
                        {{ submitLabel }}
                    </button>
                </div>
            </div>

            <div v-if="isSubmitting" class="flex flex-col gap-1">
                <progress class="progress progress-primary w-full" :value="uploadProgress" max="100"></progress>
                <div class="text-xs text-base-content/60 text-right">Uploading {{ uploadProgress }}%</div>
            </div>

            <!-- Cancel Button (for replies) -->
            <button
                v-if="replyToCommentId"
                type="button"
                class="btn btn-ghost btn-sm"
                :disabled="isSubmitting"
                @click="handleCancel"
            >
                Cancel
            </button>
        </form>
    </div>
</template>

<style scoped>
.comment-form textarea {
  max-height: calc(var(--max-height, 20) * 1.5rem);
}
</style>
