import { useThemedStyles } from '../../theme/ThemeProvider';
import { api, ApiError } from '../../api';
import { Text } from '../../components/Typography';
import { PageIntro } from '../../components/PageIntro';
import type { User } from '../../types';
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, KeyboardAvoidingView, Linking, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { colors, radius } from '../../theme';

type Contact = { id: number; name: string; role: string; avatar_url?: string | null };
type Thread = { peer: Contact; last_message: { body: string; created_at: string; from_me: boolean; has_attachments?: boolean }; unread_count: number };
type LocalAttachment = { uri: string; name: string; mimeType?: string | null; size?: number };
type Attachment = { name: string; mime: string; size: number; url: string };
type Message = { id: number; body: string; created_at: string; from_me: boolean; read_at?: string | null; attachments?: Attachment[] };
type Conversation = { peer: Contact; messages: Message[]; can_send?: boolean };

const uuid = () => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, char => { const value = Math.floor(Math.random() * 16); return (char === 'x' ? value : (value & 3) | 8).toString(16); });
const roleLabel = (role: string) => role.replaceAll('_', ' ').replace(/\b\w/g, letter => letter.toUpperCase());
const initials = (name: string) => name.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join('').toUpperCase() || '?';

export function MessagesScreen({ token, user }: { token: string; user: User }) {
  const styles = useThemedStyles(baseStyles);
  const [threads, setThreads] = useState<Thread[]>([]);
  const [contacts, setContacts] = useState<Contact[]>([]);
  const [query, setQuery] = useState('');
  const [conversation, setConversation] = useState<Conversation>();
  const [draft, setDraft] = useState('');
  const [files, setFiles] = useState<LocalAttachment[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [sending, setSending] = useState(false);
  const [error, setError] = useState('');
  const [canSend, setCanSend] = useState(user.role === 'teacher' || user.role === 'parent' || user.role === 'student');

  const loadInbox = useCallback(async (refresh = false) => {
    if (refresh) setRefreshing(true); else setLoading(true);
    try { const response = await api.get<Thread[]>('/messages', token); setThreads(response.data); setCanSend((response.meta?.can_send as boolean | undefined) ?? true); setError(''); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Could not load your messages.'); }
    finally { setLoading(false); setRefreshing(false); }
  }, [token, user.role]);

  const searchContacts = useCallback(async (value: string) => {
    if (!value.trim()) { setContacts([]); return; }
    try { const response = await api.get<Contact[]>(`/messages/contacts?search=${encodeURIComponent(value.trim())}`, token); setContacts(response.data); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Could not search people.'); }
  }, [token]);

  const open = useCallback(async (peer: Contact) => {
    setLoading(true); setError(''); setDraft(''); setFiles([]);
    try { const response = await api.get<Conversation>(`/messages/${peer.id}`, token); setConversation(response.data); setCanSend(response.data.can_send ?? true); setThreads(current => current.map(thread => thread.peer.id === peer.id ? { ...thread, unread_count: 0 } : thread)); }
    catch (reason) { setError(reason instanceof ApiError ? reason.message : 'Could not open this conversation.'); }
    finally { setLoading(false); }
  }, [token]);

  useEffect(() => { void loadInbox(); }, [loadInbox]);
  useEffect(() => { const timer = setTimeout(() => { void searchContacts(query); }, 220); return () => clearTimeout(timer); }, [query, searchContacts]);
  useEffect(() => {
    if (!conversation) return;
    const timer = setInterval(() => {
      void api.get<Conversation>(`/messages/${conversation.peer.id}`, token).then(response => {
        setConversation(current => current?.peer.id === response.data.peer.id ? response.data : current);
        setThreads(current => current.map(thread => thread.peer.id === response.data.peer.id ? { ...thread, unread_count: 0 } : thread));
      }).catch(() => undefined);
      void api.get<Thread[]>('/messages', token).then(response => setThreads(response.data)).catch(() => undefined);
    }, 3000);
    return () => clearInterval(timer);
  }, [conversation?.peer.id, token]);

  const people = useMemo(() => query.trim() ? contacts : [], [contacts, query]);
  const pickFiles = async () => {
    try {
      const result = await DocumentPicker.getDocumentAsync({ multiple: true, copyToCacheDirectory: true });
      if (result.canceled) return;
      if (files.length + result.assets.length > 5) { setError('Choose up to five files for one message.'); return; }
      const tooLarge = result.assets.find(file => (file.size ?? 0) > 10 * 1024 * 1024);
      if (tooLarge) { setError(`${tooLarge.name} is larger than 10 MB.`); return; }
      const allowed = /\.(pdf|docx?|xlsx?|pptx?|txt|csv|jpe?g|png|webp|gif)$/i;
      const invalid = result.assets.find(file => !allowed.test(file.name));
      if (invalid) { setError(`${invalid.name} is not a supported file type.`); return; }
      setFiles(current => [...current, ...result.assets]); setError('');
    } catch { setError('Unable to choose a document. Please try again.'); }
  };
  const pickImages = async () => {
    try {
      const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!permission.granted) { Alert.alert('Photo access needed', 'Allow photo library access to attach images.'); return; }
      const result = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsMultipleSelection: true, selectionLimit: Math.max(1, 5 - files.length), quality: 1 });
      if (result.canceled) return;
      const additions = result.assets.map((asset, index) => ({ uri: asset.uri, name: asset.fileName || `image-${Date.now()}-${index}.${asset.mimeType?.split('/')[1] || 'jpg'}`, mimeType: asset.mimeType, size: asset.fileSize }));
      if (files.length + additions.length > 5) { setError('Choose up to five files for one message.'); return; }
      const tooLarge = additions.find(file => (file.size ?? 0) > 10 * 1024 * 1024);
      if (tooLarge) { setError(`${tooLarge.name} is larger than 10 MB.`); return; }
      setFiles(current => [...current, ...additions]); setError('');
    } catch { setError('Unable to open your photo library. Please try again.'); }
  };
  const send = async () => {
    const body = draft.trim(); if ((!body && !files.length) || !conversation || sending || !canSend) return;
    setSending(true); const optimistic: Message = { id: -Date.now(), body, created_at: new Date().toISOString(), from_me: true, attachments: files.map(file => ({ name: file.name, mime: file.mimeType ?? 'application/octet-stream', size: file.size ?? 0, url: '' })) };
    setConversation(current => current ? { ...current, messages: [...current.messages, optimistic] } : current); setDraft('');
    try {
      const payload = new FormData();
      if (body) payload.append('body', body);
      payload.append('client_token', uuid());
      files.forEach((file, index) => payload.append(`attachments[${index}]`, { uri: file.uri, name: file.name, type: file.mimeType ?? 'application/octet-stream' } as unknown as Blob));
      const result = await api.upload<Message>(`/messages/${conversation.peer.id}`, token, payload);
      setConversation(current => current ? { ...current, messages: current.messages.map(message => message.id === optimistic.id ? result.data : message) } : current);
      setFiles([]); void loadInbox(true);
    } catch (reason) {
      setConversation(current => current ? { ...current, messages: current.messages.filter(message => message.id !== optimistic.id) } : current); setDraft(body);
      setError(reason instanceof ApiError ? reason.message : 'Message could not be sent.');
    } finally { setSending(false); }
  };

  if (conversation) return <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
    <View style={styles.screen}>
      <View style={styles.conversationHeader}>
        <Pressable accessibilityRole="button" accessibilityLabel="Back to messages" onPress={() => { setConversation(undefined); setError(''); void loadInbox(true); }} style={styles.backButton}><Ionicons name="arrow-back" size={21} color={colors.ink} /></Pressable>
        <Avatar name={conversation.peer.name} />
        <View style={styles.grow}><Text style={styles.personName}>{conversation.peer.name}</Text><Text style={styles.personMeta}>{roleLabel(conversation.peer.role)}</Text></View>
      </View>
      {error ? <Text style={styles.error}>{error}</Text> : null}
      <FlatList data={conversation.messages} keyExtractor={item => String(item.id)} contentContainerStyle={styles.messageList} keyboardShouldPersistTaps="handled" renderItem={({ item }) => <View style={[styles.bubble, item.from_me ? styles.myBubble : styles.theirBubble]}>{item.body ? <Text style={[styles.bubbleText, item.from_me && styles.myBubbleText]}>{item.body}</Text> : null}{item.attachments?.map(file => <Pressable key={`${item.id}-${file.url}`} onPress={() => void Linking.openURL(file.url).catch(() => Alert.alert('Cannot open attachment', 'Please try again.'))} style={styles.attachment}><Ionicons name="document-attach-outline" size={17} color={item.from_me ? colors.gold : colors.navy}/><View style={styles.grow}><Text numberOfLines={2} style={[styles.attachmentName, item.from_me && styles.myBubbleText]}>{file.name}</Text><Text style={[styles.attachmentMeta, item.from_me && styles.myTime]}>{Math.max(1, Math.round(file.size / 1024))} KB · Tap to download</Text></View></Pressable>)}<Text style={[styles.time, item.from_me && styles.myTime]}>{new Date(item.created_at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}{item.from_me ? ` · ${item.read_at ? 'Read' : 'Sent'}` : ''}</Text></View>} ListEmptyComponent={<View style={styles.empty}><Ionicons name="chatbubbles-outline" size={36} color={colors.gold} /><Text style={styles.emptyTitle}>Start the conversation</Text><Text style={styles.emptyCopy}>Send a message to {conversation.peer.name}.</Text></View>} />
      {canSend ? <View style={styles.composerWrap}>{files.length > 0 ? <View style={styles.selectedFiles}>{files.map((file, index) => <Pressable key={`${file.name}-${index}`} onPress={() => setFiles(current => current.filter((_, i) => i !== index))} style={styles.selectedFile}><Ionicons name="document-text-outline" size={15} color={colors.navy}/><Text numberOfLines={1} style={styles.selectedFileText}>{file.name}</Text><Ionicons name="close-circle" size={16} color={colors.muted}/></Pressable>)}</View> : null}<View style={styles.composer}><Pressable accessibilityRole="button" accessibilityLabel="Attach documents" disabled={sending || files.length >= 5} onPress={() => void pickFiles()} style={styles.attachButton}><Ionicons name="attach" size={22} color={colors.navy}/></Pressable><Pressable accessibilityRole="button" accessibilityLabel="Choose photos" disabled={sending || files.length >= 5} onPress={() => void pickImages()} style={styles.attachButton}><Ionicons name="image-outline" size={20} color={colors.navy}/></Pressable><TextInput value={draft} onChangeText={setDraft} placeholder="Write a message…" placeholderTextColor={colors.muted} style={styles.composerInput} multiline maxLength={5000} accessibilityLabel="Message text"/><Pressable accessibilityRole="button" accessibilityLabel="Send message" disabled={(!draft.trim() && !files.length) || sending} onPress={() => void send()} style={[styles.sendButton, ((!draft.trim() && !files.length) || sending) && styles.disabled]}>{sending ? <ActivityIndicator color={colors.surface} size="small" /> : <Ionicons name="send" size={18} color={colors.surface} />}</Pressable></View><Text style={styles.fileHint}>Up to 5 files, 10 MB each · JPEG, PNG, WebP, GIF, PDF and Office files</Text></View> : <View style={styles.disabledNotice}><Ionicons name="lock-closed-outline" size={15} color={colors.muted}/><Text style={styles.personMeta}>Messaging is turned off for your account. You can still read replies.</Text></View>}
    </View>
  </KeyboardAvoidingView>;

  return <View style={styles.screen}>
    <ScrollView keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void loadInbox(true)} />} contentContainerStyle={styles.inboxContent}>
      <PageIntro title="Messages" subtitle="School conversations in one place." user={user} />
      <View style={styles.searchBox}><Ionicons name="search" size={19} color={colors.muted}/><TextInput value={query} onChangeText={setQuery} placeholder="Find people by name or email" placeholderTextColor={colors.muted} style={styles.searchInput} returnKeyType="search" accessibilityLabel="Find people"/></View>
      {error ? <Text style={styles.error}>{error}</Text> : null}
      {query.trim() ? <><Text style={styles.sectionTitle}>PEOPLE</Text>{people.map(person => <PersonRow key={person.id} person={person} onPress={() => { setQuery(''); void open(person); }} />)}{!people.length && !loading && <Empty title="No people found" copy="Try another name or email address."/>}</> : <><Text style={styles.sectionTitle}>RECENT CONVERSATIONS</Text>{loading && !threads.length ? <ActivityIndicator color={colors.navy} style={styles.loader}/> : threads.map(thread => <Pressable key={thread.peer.id} onPress={() => void open(thread.peer)} style={({ pressed }) => [styles.threadRow, pressed && styles.pressed]}><Avatar name={thread.peer.name}/><View style={styles.grow}><View style={styles.nameLine}><Text numberOfLines={1} style={styles.personName}>{thread.peer.name}</Text><Text style={styles.personMeta}>{new Date(thread.last_message.created_at).toLocaleDateString()}</Text></View><Text numberOfLines={1} style={styles.lastMessage}>{thread.last_message.from_me ? 'You: ' : ''}{thread.last_message.body}</Text><Text style={styles.personMeta}>{roleLabel(thread.peer.role)}</Text></View>{thread.unread_count > 0 && <View style={styles.unread}><Text style={styles.unreadText}>{thread.unread_count}</Text></View>}</Pressable>)}{!loading && !threads.length && <Empty title="No conversations yet" copy="Search for someone at your school to start a new message."/>}</>}
      <View style={styles.note}><Ionicons name="lock-closed-outline" size={15} color={colors.gold}/><Text style={styles.noteText}>People are limited to contacts in your school. Attachments can be sent from the web app.</Text></View>
    </ScrollView>
  </View>;
}

function Avatar({ name }: { name: string }) { const styles = useThemedStyles(baseStyles); return <View style={styles.avatar}><Text style={styles.avatarText}>{initials(name)}</Text></View>; }
function PersonRow({ person, onPress }: { person: Contact; onPress: () => void }) { const styles = useThemedStyles(baseStyles); return <Pressable onPress={onPress} style={({ pressed }) => [styles.threadRow, pressed && styles.pressed]}><Avatar name={person.name}/><View style={styles.grow}><Text style={styles.personName}>{person.name}</Text><Text style={styles.personMeta}>{roleLabel(person.role)}</Text></View><Ionicons name="chevron-forward" size={17} color={colors.muted}/></Pressable>; }
function Empty({ title, copy }: { title: string; copy: string }) { const styles = useThemedStyles(baseStyles); return <View style={styles.empty}><Ionicons name="chatbubbles-outline" size={38} color={colors.gold}/><Text style={styles.emptyTitle}>{title}</Text><Text style={styles.emptyCopy}>{copy}</Text></View>; }

const baseStyles = StyleSheet.create({
  flex: { flex: 1 }, screen: { flex: 1, backgroundColor: colors.background }, inboxContent: { paddingHorizontal: 18, paddingTop: 10, paddingBottom: 28 }, grow: { flex: 1, minWidth: 0 },
  searchBox: { minHeight: 52, borderRadius: radius.card ?? 16, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.outline, paddingHorizontal: 13, flexDirection: 'row', alignItems: 'center', gap: 9, marginTop: 18 }, searchInput: { flex: 1, paddingVertical: 10, color: colors.ink, fontSize: 13 }, newButton: { width: 36, height: 36, borderRadius: 18, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.background },
  sectionTitle: { color: colors.muted, fontSize: 10, fontWeight: '700', letterSpacing: 1.1, marginTop: 24, marginBottom: 8 }, threadRow: { minHeight: 76, flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.outline }, pressed: { opacity: 0.7 }, avatar: { width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.navy }, avatarText: { color: colors.gold, fontSize: 14, fontWeight: '800' }, personName: { color: colors.ink, fontSize: 14, fontWeight: '700', flexShrink: 1 }, personMeta: { color: colors.muted, fontSize: 11, marginTop: 3 }, nameLine: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 6 }, lastMessage: { color: colors.muted, fontSize: 12, marginTop: 4 }, unread: { minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 6, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.gold }, unreadText: { color: colors.navy, fontSize: 10, fontWeight: '800' }, note: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 7, marginTop: 28 }, noteText: { color: colors.muted, fontSize: 10 }, loader: { padding: 28 }, empty: { alignItems: 'center', justifyContent: 'center', paddingHorizontal: 28, paddingVertical: 46, gap: 8 }, emptyTitle: { color: colors.ink, fontSize: 15, fontWeight: '700', textAlign: 'center' }, emptyCopy: { color: colors.muted, fontSize: 12, lineHeight: 18, textAlign: 'center' }, error: { color: '#B42318', fontSize: 12, paddingVertical: 10 },
  conversationHeader: { minHeight: 64, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 12, backgroundColor: colors.surface, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.outline }, backButton: { width: 38, height: 42, justifyContent: 'center' }, messageList: { flexGrow: 1, paddingHorizontal: 16, paddingVertical: 16, justifyContent: 'flex-end', gap: 10 }, bubble: { maxWidth: '84%', paddingHorizontal: 13, paddingVertical: 9, borderRadius: 17 }, myBubble: { alignSelf: 'flex-end', backgroundColor: colors.navy, borderBottomRightRadius: 5 }, theirBubble: { alignSelf: 'flex-start', backgroundColor: colors.surface, borderBottomLeftRadius: 5, borderWidth: 1, borderColor: colors.outline }, bubbleText: { color: colors.ink, fontSize: 13, lineHeight: 19 }, myBubbleText: { color: '#FFFFFF' }, time: { color: colors.muted, fontSize: 9, alignSelf: 'flex-end', marginTop: 3 }, myTime: { color: 'rgba(255,255,255,0.72)' }, composerWrap: { backgroundColor: colors.surface, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.outline }, composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, paddingHorizontal: 10, paddingVertical: 9 }, composerInput: { flex: 1, maxHeight: 120, minHeight: 42, borderRadius: 20, backgroundColor: colors.background, borderWidth: 1, borderColor: colors.outline, paddingHorizontal: 15, paddingTop: 10, paddingBottom: 9, color: colors.ink, fontSize: 13 }, attachButton: { width: 38, height: 42, alignItems: 'center', justifyContent: 'center' }, sendButton: { width: 42, height: 42, borderRadius: 21, backgroundColor: colors.navy, alignItems: 'center', justifyContent: 'center' }, disabled: { opacity: 0.42 }, selectedFiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, paddingHorizontal: 12, paddingTop: 10 }, selectedFile: { maxWidth: '100%', flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 14, borderWidth: 1, borderColor: colors.outline, backgroundColor: colors.background, paddingHorizontal: 8, paddingVertical: 5 }, selectedFileText: { maxWidth: 220, color: colors.ink, fontSize: 10, flexShrink: 1 }, fileHint: { color: colors.muted, fontSize: 9, paddingHorizontal: 16, paddingBottom: 7 }, attachment: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 7, borderRadius: 10, padding: 9, backgroundColor: 'rgba(255,255,255,0.1)' }, attachmentName: { color: colors.ink, fontSize: 11, fontWeight: '700' }, attachmentMeta: { color: colors.muted, fontSize: 9, marginTop: 2 }, disabledNotice: { minHeight: 54, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingHorizontal: 12, backgroundColor: colors.surface, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.outline },
});
