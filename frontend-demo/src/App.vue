<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->
<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { ApiError, clearApiToken, currentUser, currentPermissions, getApiToken, isApiConfigured, listDomains, listPosts, searchPosts, listUsers, login as apiLogin, logout as apiLogout, saveApiToken, revokeLegacyDemoTokens, createPost as apiCreatePost, updatePost as apiUpdatePost, createDomain as apiCreateDomain, trashDomain as apiTrashDomain, listTrashedDomains, restoreDomain as apiRestoreDomain, permanentlyDeleteDomain as apiPermanentlyDeleteDomain, listBookings, requestBooking as apiRequestBooking, uploadBookingFile, downloadBookingFile, type ApiUser, type ApiPermissions, type ApiFile, type ApiMessage, type ApiNotification, type ApiTokenRecord, type ApiIssuedToken, type ApiDomainMember, type ApiDomainGrant, type ApiMembershipStatus, getDomainMembership, joinDomain, leaveDomain, listDomainMembers, listDomainMembershipRequests, approveDomainMembership, removeDomainMember, listDomainGrants, addDomainUserGrant, addDomainGroupGrant, removeDomainGrant, createUser as apiCreateUser, updateUser as apiUpdateUser, deleteUser as apiDeleteUser, listFiles, uploadFile as apiUploadFile, downloadFile as apiDownloadFile, deleteFile as apiDeleteFile, listApiTokens, createApiToken as apiCreateToken, revokeApiToken as apiRevokeToken, listMessages, listNotifications, unreadNotificationCount, sendMessage as apiSendMessage, markMessageRead, deleteMessage as apiDeleteMessage, markNotificationRead } from './api';
type Page='overview'|'domains'|'media'|'content'|'bookings'|'messages'|'users'|'settings'|'website';
const page=ref<Page>('overview'), search=ref(''), selectedDomain=ref('Company'), notice=ref(''), createOpen=ref(false), language=ref('AUTO');
const loginOpen=ref(false), loginEmail=ref(''), loginPassword=ref(''), loginBusy=ref(false);
const userEditorOpen=ref(false), editingUserId=ref<number|null>(null), userName=ref(''), userAlias=ref(''), userEmail=ref(''), userPassword=ref(''), userRole=ref('user'), userSaving=ref(false);
const postTitle=ref(''), postContent=ref(''), editingPostId=ref<number|null>(null), savingPost=ref(false);
const domainCreateOpen=ref(false), domainTitle=ref(''), domainDescription=ref(''), domainParent=ref(''), domainLanguage=ref(30), savingDomain=ref(false);
const apiConfigured=isApiConfigured(), demoFixturesEnabled=import.meta.env.VITE_ENABLE_DEMO_FIXTURES==='true', previewMode=!apiConfigured&&demoFixturesEnabled, apiConnected=ref(false), apiError=ref(''), apiUser=ref<ApiUser|null>(null), apiUsers=ref<ApiUser[]>([]), permissionSnapshot=ref<ApiPermissions|null>(null), selectedDomainPermissions=ref<ApiPermissions['domain']>(null), permissionLoading=ref(false);
const domainRecords=ref<{domainid:string;userid?:number;title?:string;original_title?:string;original_lang?:number|null;title_lang?:number|null;description?:string|null;dictionary_id?:number}[]>([]);
const trashedDomainRecords=ref<{domainid:string;userid?:number}[]>([]);
const mediaFiles=ref<ApiFile[]>([]), mediaLoading=ref(false), mediaUploading=ref(false);
const apiTokens=ref<ApiTokenRecord[]>([]), tokensLoading=ref(false), tokenEditorOpen=ref(false), tokenName=ref(''), tokenExpiry=ref(30), tokenScopes=ref<string[]>(['posts.read']), tokenSaving=ref(false), issuedToken=ref<ApiIssuedToken|null>(null);
const messages=ref<ApiMessage[]>([]), notifications=ref<ApiNotification[]>([]), unreadCount=ref(0), messagesLoading=ref(false), messageRecipient=ref(''), messageContent=ref(''), messageSending=ref(false), messageView=ref<'messages'|'notifications'>('messages');
const domainTrashMode=ref(false);
const domainSearch=ref(''), domainViewMode=ref<'search'|'tree'>('search');
const expandedDomainIds=ref(new Set<string>());
const membershipStatus=ref<ApiMembershipStatus|null>(null), domainMembers=ref<ApiDomainMember[]>([]), membershipRequests=ref<ApiDomainMember[]>([]);
const domainGrants=ref<{users:ApiDomainGrant[];groups:ApiDomainGrant[]}>({users:[],groups:[]});
const domainAdministrationErrors=ref<string[]>([]);
const grantUserId=ref(''), grantGroupId=ref(''), membershipBusy=ref(false), grantsBusy=ref(false);
type UiPost={id:number;title:string;content:string;domain:string;status:string;updated:string};
type UiBooking={id:string;customer:string;service:string;date:string;status:string;providerId?:number;requesterId?:number;rawStatus?:string};
type UiDomainTreeNode={title:string;domainid:string;depth:number;children:string[]};
const samplePosts:UiPost[]=[{id:1,title:'Welcome to the new website',content:'Welcome to YVSOU-CMS.',domain:'Company',status:'Published',updated:'Dec 15, 2026'},{id:2,title:'Getting started with YVSOU-CMS',content:'A quick introduction.',domain:'Knowledge base',status:'Published',updated:'Dec 14, 2026'}];
const sampleBookings:UiBooking[]=[{id:'BK-2026-0184',customer:'Olivia Chen',service:'Consultation',date:'Dec 18, 2026',status:'Confirmed'},{id:'BK-2026-0183',customer:'Noah Williams',service:'Demo session',date:'Dec 19, 2026',status:'Pending'}];
const sampleDomains=[{domainid:'1',userid:1,title:'Company',original_title:'Company',original_lang:30,title_lang:30,dictionary_id:1},{domainid:'1.2',userid:1,title:'Knowledge base',original_title:'Knowledge base',original_lang:30,title_lang:30,dictionary_id:2}];
const sampleTree:UiDomainTreeNode[]=[{title:'Company',domainid:'1',depth:0,children:[]},{title:'Knowledge base',domainid:'1.2',depth:1,children:[]}];
const posts=ref<UiPost[]>([]);
const bookings=ref<UiBooking[]>([]);
const tree=ref<UiDomainTreeNode[]>([]);
const nav=[{group:'WORKSPACE',items:[{id:'overview',label:'Overview',icon:'▦'},{id:'domains',label:'Domains',icon:'⌘'},{id:'media',label:'Media library',icon:'▧'},{id:'content',label:'Content',icon:'▤'},{id:'bookings',label:'Bookings',icon:'▣'}]},{group:'COMMUNICATION',items:[{id:'messages',label:'Messages',icon:'✉'}]},{group:'MANAGEMENT',items:[{id:'users',label:'Users & rights',icon:'♙'},{id:'settings',label:'Settings',icon:'⚙'}]}];
const visibleNav=computed(()=>nav.map(group=>({...group,items:group.items.filter(item=>{
 if(!apiUser.value)return ['overview','domains','content'].includes(item.id);
 if(item.id==='domains')return hasApiScope('domains.read');
 if(item.id==='content')return hasApiScope('posts.read');
 if(item.id==='media')return hasApiScope('files.read');
 if(item.id==='bookings')return hasApiScope('bookings.read');
 if(item.id==='messages')return hasApiScope('messages.read')||hasApiScope('messages.write');
 if(item.id==='users')return apiUser.value.role==='admin'&&hasApiScope('users.read');
 return true;
})})).filter(group=>group.items.length>0));
const heading:Record<Page,string>={overview:'Overview',domains:'Domain management',media:'Media library',content:'Content',bookings:'Bookings',messages:'Messages & notifications',users:'Users & rights',settings:'Settings',website:'Website preview'};
const visiblePosts=computed(()=>posts.value.filter(x=>(x.title+x.domain+x.status).toLowerCase().includes(search.value.toLowerCase())));
const visibleBookings=computed(()=>bookings.value.filter(x=>(x.id+x.customer+x.service+x.status).toLowerCase().includes(search.value.toLowerCase())));
const selectedDomainRecord=computed(()=>{
 const match=selectedDomain.value.match(/^Domain (\d+(?:\.\d+)*)$/);
 return match ? domainRecords.value.find(item=>item.domainid===match[1]) : undefined;
});
const selectedDomainParentId=computed(()=>{
 const id=selectedDomainRecord.value?.domainid;
 return id?.includes('.') ? id.slice(0,id.lastIndexOf('.')) : 'Root directory';
});
const domainSearchResults=computed(()=>{
 const term=domainSearch.value.trim().toLocaleLowerCase();
 if(!term)return [];
 return domainRecords.value.filter(item=>
  [item.title,item.original_title,item.domainid].some(value=>(value||'').toLocaleLowerCase().includes(term))
 ).sort((a,b)=>(a.title||'').localeCompare(b.title||''));
});
const visibleTree=computed(()=>tree.value.filter(node=>{
 const parts=node.domainid.split('.');
 for(let i=1;i<parts.length;i++){
  if(!expandedDomainIds.value.has(parts.slice(0,i).join('.')))return false;
 }
 return true;
}));
function domainHasChildren(domainId:string){return domainRecords.value.some(item=>item.domainid.startsWith(domainId+'.'))}
function selectDomain(domainId:string){
 selectedDomain.value='Domain '+domainId;
 const parts=domainId.split('.');
 for(let i=1;i<parts.length;i++)expandedDomainIds.value.add(parts.slice(0,i).join('.'));
}
function toggleDomainNode(domainId:string){
 const next=new Set(expandedDomainIds.value);
 if(next.has(domainId))next.delete(domainId);else next.add(domainId);
 expandedDomainIds.value=next;
}
const mayManageSelectedDomain=computed(()=>!!selectedDomainRecord.value&&!!selectedDomainPermissions.value?.manage_domain);
const selectedTrashedDomainRecord=computed(()=>trashedDomainRecords.value.find(item=>('Domain '+item.domainid)===selectedDomain.value));
const canCreateChildDomain=computed(()=>!!apiUser.value&&hasApiScope('domains.write')&&!!selectedDomainPermissions.value?.add_child);
const canWriteContent=computed(()=>previewMode||(!!apiUser.value&&hasApiScope('posts.write')&&!!selectedDomainPermissions.value?.write_directory));
const canManageUsers=computed(()=>!!apiUser.value&&apiUser.value.role==='admin'&&hasApiScope('users.write'));
const availableTokenScopes=['users.read','users.write','posts.read','posts.write','comments.read','comments.write','domains.read','domains.write','domains.permissions','domains.members','files.read','files.write','bookings.read','bookings.write','messages.read','messages.write','search.read'];
let permissionRequestVersion=0;
const mayManageSelectedTrashedDomain=computed(()=>!!apiUser.value&&!!selectedTrashedDomainRecord.value&&selectedTrashedDomainRecord.value.userid===apiUser.value.id);
function notify(message:string){notice.value=message;window.setTimeout(()=>notice.value='',2600)}
function go(target:string){
 if(!apiConfigured&&!previewMode&&['bookings','users','settings'].includes(target)){notify('Connect this frontend to a YVSOU-CMS API before opening administrative modules.');return}
 if(target==='domains'&&apiConfigured&&apiUser.value&&!hasApiScope('domains.read')){notify('Your API token does not include domain read access.');return}
 if(target==='messages'&&apiConfigured&&(!apiUser.value||(!hasApiScope('messages.read')&&!hasApiScope('messages.write')))){notify('Your API token does not include messaging access.');return}
 if(target==='media'&&apiConfigured&&(!apiUser.value||!hasApiScope('files.read'))){notify('Your API token does not include file read access.');return}
 if(target==='content'&&apiConfigured&&apiUser.value&&!hasApiScope('posts.read')){notify('Your API token does not include content read access.');return}
 if(target==='bookings'&&apiConfigured&&(!apiUser.value||!hasApiScope('bookings.read'))){notify('Sign in with a token that has booking read access.');return}
 if(target==='users'&&apiConfigured&&(!apiUser.value||apiUser.value.role!=='admin'||!hasApiScope('users.read'))){notify('User administration is not available to this account or token.');return}
 if(target==='settings'&&apiConfigured&&!apiUser.value){notify('Sign in to view workspace settings.');return}
 page.value=target as Page;search.value=''
}
async function refreshPermissions(){
 try{
  const snapshot=await currentPermissions();permissionSnapshot.value=snapshot;
  const match=selectedDomain.value.match(/^Domain (\d+(?:\.\d+)*)$/);
  if(match&&!domainTrashMode.value){const domainSnapshot=await currentPermissions(match[1]);selectedDomainPermissions.value=domainSnapshot.domain}
 }catch(error){showApiError(error)}
}
function showApiError(error:unknown){apiError.value=error instanceof ApiError?error.message:'The API request failed.';notify(apiError.value);if(error instanceof ApiError&&error.status===403)void refreshPermissions()}
function browserLanguageId(): number {
 const locale=(navigator.language||'en').toLowerCase();
 if(locale.startsWith('zh-tw')||locale.startsWith('zh-hk')||locale.startsWith('zh-hant'))return 2;
 if(locale.startsWith('zh'))return 1;
 if(locale.startsWith('ja'))return 5;
 if(locale.startsWith('ko'))return 10;
 if(locale.startsWith('es'))return 6;
 if(locale.startsWith('fr'))return 3;
 if(locale.startsWith('de'))return 4;
 if(locale.startsWith('ru'))return 7;
 if(locale.startsWith('pt'))return 9;
 if(locale.startsWith('it'))return 8;
 if(locale.startsWith('vi'))return 11;
 if(locale.startsWith('ar'))return 12;
 if(locale.startsWith('hi'))return 13;
 if(locale.startsWith('tr'))return 14;
 return 30;
}
async function loadPublicData(languageId=browserLanguageId()){
 try{
  const [remotePosts,remoteDomains]=await Promise.all([listPosts(),listDomains(languageId)]);
  domainRecords.value=remoteDomains.map(domain=>({domainid:domain.domainid,userid:domain.userid,title:domain.title||domain.original_title||('Domain '+domain.domainid),original_title:domain.original_title||'',original_lang:domain.original_lang??null,title_lang:domain.title_lang??null,description:domain.description??null,dictionary_id:domain.dictionary_id??Number(domain.domainid.split('.').pop())}));
  const labels=new Map(domainRecords.value.map(domain=>[domain.domainid,domain.title||('Domain '+domain.domainid)]));
  posts.value=remotePosts.map(post=>({id:post.id,title:post.post_title,content:post.post_content||'',domain:post.domain_id?(labels.get(post.domain_id)||'Domain '+post.domain_id):'—',status:post.post_status===0?'Published':'Draft',updated:post.updated_at||post.post_date||'—'}));
  const visibleDepth=(domainId:string)=>domainId.split('.').length-1;
  tree.value=[...domainRecords.value]
   .sort((a,b)=>a.domainid.localeCompare(b.domainid,undefined,{numeric:true}))
   .map(domain=>({title:domain.title||('Domain '+domain.domainid),domainid:domain.domainid,depth:visibleDepth(domain.domainid),children:[]}));
  if(tree.value.length&&!domainRecords.value.some(item=>'Domain '+item.domainid===selectedDomain.value))selectDomain(tree.value[0].domainid);
  apiConnected.value=true;apiError.value='';
 }catch(error){showApiError(error)}
}
function toggleLanguage(){
 if(language.value==='AUTO'){language.value='EN';void loadPublicData(30);return}
 if(language.value==='EN'){language.value='简体中文';void loadPublicData(1);return}
 language.value='AUTO';void loadPublicData();
}
async function loadAuthenticatedData(){const [user,permissions]=await Promise.all([currentUser(),currentPermissions()]);apiUser.value=user;permissionSnapshot.value=permissions;apiUsers.value=user.role==='admin'&&permissions.api_scopes.includes('users.read')?await listUsers():[];apiConnected.value=true;await loadMediaFiles();await loadApiTokens();await loadCommunication()}
async function runContentSearch(){
 const term=search.value.trim();
 if(term.length<2){notify('Enter at least two characters to search public content.');return}
 try{
  const results=await searchPosts(term);
  const labels=new Map(domainRecords.value.map(domain=>[domain.domainid,domain.title||('Domain '+domain.domainid)]));
  posts.value=results.map(post=>({id:post.id,title:post.post_title,content:post.post_content||'',domain:post.domain_id?(labels.get(post.domain_id)||'Domain '+post.domain_id):'—',status:'Published',updated:post.updated_at||post.post_date||'—'}));
  notify(results.length+' public result(s) found.');
 }catch(error){showApiError(error)}
}
async function loadTrashedDomains(){trashedDomainRecords.value=await listTrashedDomains()}
async function loadCommunication(){
 if(!apiUser.value){messages.value=[];notifications.value=[];unreadCount.value=0;return}
 messagesLoading.value=true;
 try{
  const tasks:Promise<unknown>[]=[];
  if(hasApiScope('messages.read')){
   tasks.push(listMessages().then(value=>messages.value=value));
   tasks.push(listNotifications().then(value=>notifications.value=value));
   tasks.push(unreadNotificationCount().then(value=>unreadCount.value=value.unread_count));
  }
  await Promise.all(tasks);
 }catch(error){showApiError(error)}finally{messagesLoading.value=false}
}
async function sendNewMessage(){
 const recipient=Number(messageRecipient.value);
 if(!Number.isInteger(recipient)||recipient<=0||!messageContent.value.trim()){notify('Enter a valid recipient ID and message.');return}
 if(!hasApiScope('messages.write')){notify('Your API token does not include message write access.');return}
 messageSending.value=true;
 try{await apiSendMessage({to_userid:recipient,message:messageContent.value.trim()});messageRecipient.value='';messageContent.value='';await loadCommunication();notify('Message sent.')}
 catch(error){showApiError(error)}finally{messageSending.value=false}
}
async function markReadMessage(message:ApiMessage){
 try{await markMessageRead(message.msgid);await loadCommunication();notify('Message marked as read.')}catch(error){showApiError(error)}
}
async function removeMessage(message:ApiMessage){
 if(!window.confirm('Delete this message?'))return;
 try{await apiDeleteMessage(message.msgid);await loadCommunication();notify('Message deleted.')}catch(error){showApiError(error)}
}
async function markReadNotification(notification:ApiNotification){
 try{await markNotificationRead(notification.msgid);await loadCommunication();notify('Notification marked as read.')}catch(error){showApiError(error)}
}
async function loadApiTokens(){
 if(!hasApiScope('tokens.manage')){apiTokens.value=[];return}
 tokensLoading.value=true;
 try{apiTokens.value=await listApiTokens()}catch(error){showApiError(error)}finally{tokensLoading.value=false}
}
function openTokenEditor(){tokenName.value='';tokenExpiry.value=30;tokenScopes.value=['posts.read'];issuedToken.value=null;tokenEditorOpen.value=true}
async function saveApiToken(){
 if(!hasApiScope('tokens.manage')){notify('Your primary token cannot manage API tokens.');return}
 if(!tokenName.value.trim()||!tokenScopes.value.length){notify('Enter a token name and select at least one scope.');return}
 tokenSaving.value=true;
 try{issuedToken.value=await apiCreateToken({name:tokenName.value.trim(),scopes:[...tokenScopes.value],expires_in_days:tokenExpiry.value});await loadApiTokens();notify('API token created. Copy it now; it will not be shown again.')}
 catch(error){showApiError(error)}finally{tokenSaving.value=false}
}
async function revokeToken(token:ApiTokenRecord){
 if(!hasApiScope('tokens.manage')||token.is_revoked)return;
 if(!window.confirm('Revoke API token '+token.name+'?'))return;
 try{await apiRevokeToken(token.id);await loadApiTokens();notify('API token revoked.')}catch(error){showApiError(error)}
}
async function copyIssuedToken(){
 if(!issuedToken.value)return;
 try{await navigator.clipboard.writeText(issuedToken.value.access_token);notify('Token copied to clipboard.')}
 catch{notify('Clipboard access was denied. Select and copy the token manually.')}
}
async function loadMediaFiles(){
 if(!apiUser.value||!hasApiScope('files.read')){mediaFiles.value=[];return}
 mediaLoading.value=true;
 try{mediaFiles.value=await listFiles()}catch(error){showApiError(error)}finally{mediaLoading.value=false}
}
async function uploadMedia(event:Event){
 const input=event.target as HTMLInputElement;const file=input.files?.[0];if(!file)return;
 if(!hasApiScope('files.write')){notify('Your API token does not include file write access.');input.value='';return}
 mediaUploading.value=true;
 try{await apiUploadFile(file);await loadMediaFiles();notify('File uploaded.')}catch(error){showApiError(error)}finally{mediaUploading.value=false;input.value=''}
}
async function downloadMediaFile(file:ApiFile){
 try{const blob=await apiDownloadFile(file.id);const url=URL.createObjectURL(blob);const link=document.createElement('a');link.href=url;link.download=file.download_name;link.click();URL.revokeObjectURL(url)}catch(error){showApiError(error)}
}
async function deleteMediaFile(file:ApiFile){
 if(!hasApiScope('files.write')||!window.confirm('Delete '+file.download_name+'?'))return;
 try{await apiDeleteFile(file.id);await loadMediaFiles();notify('File deleted.')}catch(error){showApiError(error)}
}
async function loadBookings(){const items=await listBookings();bookings.value=items.map(item=>({id:String(item.id),customer:'User #'+item.requester_id,service:item.post_title||('Post #'+item.post_id),date:new Date(item.created_at).toLocaleDateString(),status:item.status==='relay'?'Confirmed':'Pending',providerId:item.provider_id,requesterId:item.requester_id,rawStatus:item.status}))}
function hasApiScope(scope:string){return !!permissionSnapshot.value?.api_scopes.includes(scope)}
async function loadDomainAdministration(domainId:string, canMembers:boolean, canPermissions:boolean){
 membershipStatus.value=null;domainMembers.value=[];membershipRequests.value=[];domainGrants.value={users:[],groups:[]};domainAdministrationErrors.value=[];
 const recordError=(resource:string,error:unknown)=>domainAdministrationErrors.value.push(resource+': '+(error instanceof ApiError?error.message:'Unable to load this resource.'));
 const tasks:Promise<unknown>[]=[];
 if(hasApiScope('domains.members'))tasks.push(getDomainMembership(domainId).then(value=>membershipStatus.value=value).catch(error=>recordError('Membership status',error)));
 if(canMembers&&hasApiScope('domains.members')){tasks.push(listDomainMembers(domainId).then(value=>domainMembers.value=value).catch(error=>recordError('Domain members',error)));tasks.push(listDomainMembershipRequests(domainId).then(value=>membershipRequests.value=value).catch(error=>recordError('Membership requests',error)));}
 if(canPermissions&&hasApiScope('domains.permissions'))tasks.push(listDomainGrants(domainId).then(value=>domainGrants.value=value).catch(error=>recordError('Permission grants',error)));
 await Promise.all(tasks);
}
async function refreshDomainAdministration(){const id=selectedDomainRecord.value?.domainid;if(id)await loadDomainAdministration(id,!!selectedDomainPermissions.value?.manage_members,!!selectedDomainPermissions.value?.manage_permissions)}
async function performMembership(action:()=>Promise<unknown>, success:string){if(!selectedDomainRecord.value||!apiUser.value)return;membershipBusy.value=true;try{await action();await refreshDomainAdministration();notify(success)}catch(error){showApiError(error)}finally{membershipBusy.value=false}}
async function addUserGrant(){const id=Number(grantUserId.value);if(!Number.isInteger(id)||id<=0){notify('Enter a valid numeric user ID.');return}if(!selectedDomainRecord.value)return;grantsBusy.value=true;try{await addDomainUserGrant(selectedDomainRecord.value.domainid,id);grantUserId.value='';await refreshDomainAdministration();notify('User grant added.')}catch(error){showApiError(error)}finally{grantsBusy.value=false}}
async function addGroupGrant(){const id=grantGroupId.value.trim();if(!/^\d+(?:\.\d+)*$/.test(id)){notify('Enter a full numeric domain path.');return}if(!selectedDomainRecord.value)return;grantsBusy.value=true;try{await addDomainGroupGrant(selectedDomainRecord.value.domainid,id);grantGroupId.value='';await refreshDomainAdministration();notify('Group grant added.')}catch(error){showApiError(error)}finally{grantsBusy.value=false}}
async function deleteGrant(type:'user'|'group',grantId:number){if(!selectedDomainRecord.value||!window.confirm('Remove this permission grant?'))return;grantsBusy.value=true;try{await removeDomainGrant(selectedDomainRecord.value.domainid,type,grantId);await refreshDomainAdministration();notify('Permission grant removed.')}catch(error){showApiError(error)}finally{grantsBusy.value=false}}
async function loadSelectedDomainPermissions(){
 const match=selectedDomain.value.match(/^Domain (\d+(?:\.\d+)*)$/);
 const requestVersion=++permissionRequestVersion;
 membershipStatus.value=null;domainMembers.value=[];membershipRequests.value=[];domainGrants.value={users:[],groups:[]};
 if(!apiUser.value||domainTrashMode.value||!match){selectedDomainPermissions.value=null;permissionLoading.value=false;return}
 selectedDomainPermissions.value=null;
 permissionLoading.value=true;
 try{const snapshot=await currentPermissions(match[1]);if(requestVersion===permissionRequestVersion){selectedDomainPermissions.value=snapshot.domain;await loadDomainAdministration(match[1],!!snapshot.domain?.manage_members,!!snapshot.domain?.manage_permissions)}}
 catch(error){if(requestVersion===permissionRequestVersion){selectedDomainPermissions.value=null;if(error instanceof ApiError&&error.status===401){clearApiToken();apiUser.value=null;permissionSnapshot.value=null}showApiError(error)}}
 finally{if(requestVersion===permissionRequestVersion)permissionLoading.value=false}
}
async function submitLogin(){
 loginBusy.value=true;
 try{
  const result=await apiLogin(loginEmail.value,loginPassword.value);saveApiToken(result.access_token);apiUser.value=result.user;loginPassword.value='';loginOpen.value=false;
  await loadPublicData();
  try{await loadAuthenticatedData();if(hasApiScope('tokens.manage'))await revokeLegacyDemoTokens();await loadBookings()}catch(error){apiError.value=error instanceof ApiError?error.message:'Some authenticated resources are unavailable.'}
  notify('Connected as '+result.user.name+'.');
 }catch(error){showApiError(error)}finally{loginBusy.value=false}
}
async function disconnectApi(){try{if(getApiToken())await apiLogout()}catch{/* Clear expired local session too. */}clearApiToken();apiUser.value=null;apiUsers.value=[];permissionSnapshot.value=null;selectedDomainPermissions.value=null;notify('API session disconnected.')}
function openCreateUser(){
 editingUserId.value=null;userName.value='';userAlias.value='';userEmail.value='';userPassword.value='';userRole.value='user';userEditorOpen.value=true;
}
function openEditUser(user:ApiUser){
 editingUserId.value=user.id;userName.value=user.name;userAlias.value=user.alias_name||'';userEmail.value=user.email;userPassword.value='';userRole.value=user.role||'user';userEditorOpen.value=true;
}
async function saveUser(){
 if(!canManageUsers.value){notify('Your account cannot administer users.');return}
 if(!userName.value.trim()||!userEmail.value.trim()||(editingUserId.value===null&&!userPassword.value)){notify('Name, email, and a password for new users are required.');return}
 userSaving.value=true;
 try{
  if(editingUserId.value===null){
   await apiCreateUser({name:userName.value.trim(),alias_name:userAlias.value.trim()||undefined,email:userEmail.value.trim(),password:userPassword.value});
   notify('User created.');
  }else{
   await apiUpdateUser(editingUserId.value,{name:userName.value.trim(),alias_name:userAlias.value.trim()||undefined,email:userEmail.value.trim(),...(userPassword.value?{password:userPassword.value}:{}),role:userRole.value});
   notify('User updated.');
  }
  apiUsers.value=await listUsers();userEditorOpen.value=false;
 }catch(error){showApiError(error)}finally{userSaving.value=false}
}
async function deleteUser(user:ApiUser){
 if(!canManageUsers.value||user.id===apiUser.value?.id)return;
 if(!window.confirm('Delete user '+user.name+'? This operation cannot be undone.'))return;
 try{await apiDeleteUser(user.id);apiUsers.value=await listUsers();notify('User deleted.')}
 catch(error){showApiError(error)}
}
function openNewPost(){editingPostId.value=null;postTitle.value='';postContent.value='';createOpen.value=true}
function openNewPostForSelectedDomain(){
 if(!selectedDomainRecord.value){notify('Select a domain before creating content.');return}
 openNewPost();
}
function openCreateChildDomain(){
 if(!selectedDomainRecord.value){notify('Select a parent domain first.');return}
 if(!canCreateChildDomain.value){notify('You do not have permission to add a child domain here.');return}
 domainParent.value=selectedDomainRecord.value.domainid;
 domainTitle.value='';domainDescription.value='';
 domainCreateOpen.value=true;
}
function openEditPost(post:{id:number;title:string;content:string}){editingPostId.value=post.id;postTitle.value=post.title;postContent.value=post.content;createOpen.value=true}
async function savePost(){
 if(!apiConfigured&&!previewMode){notify('Connect this frontend to a YVSOU-CMS API before creating content.');return}
 if(apiConfigured&&!apiUser.value){loginOpen.value=true;notify('Sign in before writing to the connected CMS.');return}
 if(!postTitle.value.trim()||!postContent.value.trim()){notify('Title and content are required.');return}
 savingPost.value=true;
 try{
  if(apiConfigured&&apiUser.value){
   if(editingPostId.value!==null)await apiUpdatePost(editingPostId.value,{post_title:postTitle.value.trim(),post_content:postContent.value});
   else{
    const domain=domainRecords.value.find(item=>('Domain '+item.domainid)===selectedDomain.value)?.domainid;
    if(!domain)throw new Error('Select a live domain before creating content.');
    await apiCreatePost({groupid:domain,post_title:postTitle.value.trim(),post_content:postContent.value});
   }
   await loadPublicData();notify(editingPostId.value!==null?'Content updated.':'Content created.');
  }else if(previewMode){posts.value.unshift({id:Date.now(),title:postTitle.value.trim(),content:postContent.value,domain:selectedDomain.value,status:'Draft',updated:'Just now'});notify('A local preview draft was created; it was not saved to a CMS server.')}else{throw new Error('No CMS API is connected.');}
  createOpen.value=false;page.value='content';
 }catch(error){showApiError(error)}finally{savingPost.value=false}
}
async function trashSelectedDomain(){
 const domain=selectedDomainRecord.value;
 if(!domain){notify('Select a live domain first.');return}
 if(!apiConfigured||!apiUser.value){loginOpen.value=true;notify('Sign in to manage a live domain.');return}
 if(!mayManageSelectedDomain.value){notify('The core has not granted domain-management permission.');return}
 if(!window.confirm('Move '+selectedDomain.value+' to trash? Its child domains will not be trashed.'))return;
 try{await apiTrashDomain(domain.domainid);await loadPublicData();notify('Domain moved to trash. Child domains were left unchanged.')}catch(error){showApiError(error)}
}

async function showDomainTrash(){
 if(!apiUser.value){loginOpen.value=true;notify('Sign in to view your trashed domains.');return}
 try{await loadTrashedDomains();domainTrashMode.value=true;const first=trashedDomainRecords.value[0];if(first)selectedDomain.value='Domain '+first.domainid}catch(error){showApiError(error)}
}
async function showActiveDomains(){domainTrashMode.value=false;const first=domainRecords.value[0];if(first)selectDomain(first.domainid)}
async function restoreSelectedDomain(){
 const domain=selectedTrashedDomainRecord.value;
 if(!domain){notify('Select a trashed domain first.');return}
 if(!mayManageSelectedTrashedDomain.value){notify('Only the domain creator may restore this trashed domain.');return}
 if(!window.confirm('Restore '+selectedDomain.value+'? Its children will remain in their current trash state.'))return;
 try{await apiRestoreDomain(domain.domainid);await loadPublicData();await loadTrashedDomains();await showActiveDomains();notify('Domain restored. Children were not changed.')}catch(error){showApiError(error)}
}
async function permanentlyDeleteSelectedDomain(){
 const domain=selectedTrashedDomainRecord.value;
 if(!domain){notify('Select a trashed domain first.');return}
 if(!mayManageSelectedTrashedDomain.value){notify('Only the domain creator may permanently delete this trashed domain.');return}
 if(!window.confirm('Permanently delete '+selectedDomain.value+' and its descendants? Every descendant must already be trashed. This cannot be undone.'))return;
 try{await apiPermanentlyDeleteDomain(domain.domainid);await loadTrashedDomains();const first=trashedDomainRecords.value[0];selectedDomain.value=first?'Domain '+first.domainid:'Company';notify('Domain subtree permanently deleted.')}catch(error){showApiError(error)}
}

async function saveNewDomain(){
 if(!domainTitle.value.trim()||!domainParent.value){notify('Parent domain and title are required.');return}
 savingDomain.value=true;
 try{
  if(!apiConfigured||!apiUser.value)throw new Error('Sign in to create a domain.');
  const created=await apiCreateDomain({parent_domainid:domainParent.value,title:domainTitle.value.trim(),lang:domainLanguage.value,description:domainDescription.value.trim()||undefined});
  await loadPublicData();
  domainCreateOpen.value=false;domainTitle.value='';domainDescription.value='';
  if(created.domainid)selectDomain(created.domainid);
  domainViewMode.value='search';domainSearch.value='';
  notify('Subdirectory created.');
 }catch(error){showApiError(error)}finally{savingDomain.value=false}
}

async function requestFile(postId:number){
 if(!apiConfigured){notify('File requests require a connected CMS API.');return}
 if(!apiUser.value){loginOpen.value=true;notify('Sign in to request a file.');return}
 try{await apiRequestBooking(postId);await loadBookings();go('bookings');notify('File request sent to the post owner.')}catch(error){showApiError(error)}
}
async function uploadBooking(event:Event,bookingId:string){
 const input=event.target as HTMLInputElement;const file=input.files?.[0];if(!file)return;
 try{await uploadBookingFile(Number(bookingId),file);await loadBookings();notify('File uploaded for the requester.')}catch(error){showApiError(error)}finally{input.value=''}
}
async function downloadBooking(bookingId:string){
 try{const blob=await downloadBookingFile(Number(bookingId));const url=URL.createObjectURL(blob);const link=document.createElement('a');link.href=url;link.download='booking-'+bookingId+'-file';link.click();URL.revokeObjectURL(url)}catch(error){showApiError(error)}
}
function toggleBooking(id:string){if(apiConfigured){loginOpen.value=!apiUser.value;notify(apiUser.value?'Booking changes are handled through the live upload/download workflow.':'Sign in to access live bookings.');return}if(!previewMode){notify('Connect this frontend to a YVSOU-CMS API to manage bookings.');return}const item=bookings.value.find(x=>x.id===id);if(item)item.status=item.status==='Pending'?'Confirmed':'Pending'}
watch([selectedDomain,domainTrashMode,apiUser],()=>{void loadSelectedDomainPermissions()});
onMounted(async()=>{if(!apiConfigured){if(previewMode){posts.value=[...samplePosts];bookings.value=[...sampleBookings];domainRecords.value=sampleDomains;tree.value=[...sampleTree];selectDomain('1');}else{posts.value=[];bookings.value=[];domainRecords.value=[];tree.value=[];apiError.value='API URL is not configured. Set VITE_API_BASE_URL to connect to a CMS server.';}return;}posts.value=[];bookings.value=[];domainRecords.value=[];tree.value=[];await loadPublicData();if(getApiToken()){try{await loadAuthenticatedData();await revokeLegacyDemoTokens();await loadBookings()}catch(error){clearApiToken();apiUser.value=null;permissionSnapshot.value=null;showApiError(error)}}});
</script>

<template>
  <div class="shell">
    <aside class="sidebar">
      <a class="brand" href="#" @click.prevent="go('overview')"><span class="brand-mark">Y</span><span><b>YVSOU</b><small>CONTENT PLATFORM</small></span></a>
      <div class="workspace"><span class="workspace-icon">H</span><span><b>Hangzhou Workspace</b><small>Administration</small></span><span class="chevron">⌄</span></div>
      <nav v-for="group in visibleNav" :key="group.group" class="nav-group">
        <p>{{ group.group }}</p>
        <button v-for="item in group.items" :key="item.id" class="nav-item" :class="{active:page===item.id}" @click="go(item.id)"><span>{{ item.icon }}</span>{{ item.label }}<i v-if="item.id==='bookings'">3</i></button>
      </nav>
      <div class="sidebar-foot">
        <button class="nav-item" :class="{active:page==='website'}" @click="go('website')"><span>↗</span>View website</button>
        <div class="profile"><span class="avatar">{{ apiUser ? apiUser.name.slice(0,2).toUpperCase() : 'G' }}</span><span><b>{{ apiUser?.name || 'Public visitor' }}</b><small>{{ apiUser ? (apiUser.role==='admin'?'Administrator':'Authenticated user') : 'Read-only access' }}</small></span><i v-if="apiUser">···</i></div>
      </div>
    </aside>

    <main class="main">
      <header class="topbar"><div class="crumb">Workspace <span>/</span> <b>{{ heading[page] }}</b></div><div class="top-actions"><span v-if="apiConfigured && !apiUser" class="visitor-pill">Public visitor · read-only</span><span class="demo"><i></i> {{ apiConnected ? 'API CONNECTED' : (previewMode ? 'LOCAL PREVIEW' : 'API NOT CONFIGURED') }}</span><button v-if="apiConfigured && !apiUser" class="secondary api-connect" @click="loginOpen=true">Sign in</button><button v-if="apiUser" class="secondary api-connect" @click="disconnectApi">Sign out</button><button class="round" @click="notify('Help documentation is not configured yet.')">?</button><button class="round" @click="notify('Notification center is not connected yet.')">♧</button><button class="lang" @click="toggleLanguage">{{ language }}⌄</button></div></header>
      <div class="content">
        <template v-if="page==='overview'">
          <div class="page-head"><div><p class="eyebrow">{{ apiConfigured && !apiUser ? 'PUBLIC WORKSPACE' : 'CONTENT PLATFORM' }}</p><h1>{{ apiConfigured && !apiUser ? 'Welcome to YVSOU-CMS' : 'Workspace overview' }} <em>✦</em></h1><p class="muted">{{ apiConfigured && !apiUser ? 'Explore public domains and published content. Sign in to access your workspace.' : 'Here’s what’s happening across your content platform.' }}</p></div><button v-if="canWriteContent" class="primary" @click="openNewPost()">＋ Create content</button></div>
          <section v-if="apiConfigured && !apiUser" class="public-welcome"><div><p class="eyebrow">OPEN KNOWLEDGE · PUBLIC ACCESS</p><h2>Discover content.<br><em>Explore domains.</em></h2><p>Browse published material and publicly visible domains without creating an account. Sign in only when you need private resources or editing tools.</p><div class="welcome-actions"><button class="primary" @click="go('content')">Explore content <span>→</span></button><button class="secondary" @click="go('domains')">Browse domains</button></div></div><div class="welcome-stat"><span class="welcome-orbit">Y</span><strong>{{ domainRecords.length }}</strong><b>public domains</b><small>Available to browse now</small></div></section>
          <div v-else-if="previewMode" class="metrics">
            <article class="metric"><div>Total domains <span class="metric-icon violet">⌘</span></div><strong>24</strong><small><b class="up">↑ 12%</b> from last month</small><div class="bars purple"><i v-for="n in 8" :key="n" :style="{height:(12+(n*13)%25)+'px'}"></i></div></article>
            <article class="metric"><div>Published content <span class="metric-icon blue">▤</span></div><strong>186</strong><small><b class="up">↑ 8.4%</b> from last month</small><div class="bars sky"><i v-for="n in 8" :key="n" :style="{height:(12+(n*17)%27)+'px'}"></i></div></article>
            <article class="metric"><div>Pending bookings <span class="metric-icon orange">▣</span></div><strong>8</strong><small><b class="warn">3 need attention</b></small><div class="bars amber"><i v-for="n in 8" :key="n" :style="{height:(12+(n*11)%25)+'px'}"></i></div></article>
            <article class="metric"><div>Active users <span class="metric-icon green">♙</span></div><strong>1,284</strong><small><b class="up">↑ 16%</b> from last month</small><div class="bars mint"><i v-for="n in 8" :key="n" :style="{height:(12+(n*15)%27)+'px'}"></i></div></article>
          </div>
          <p v-if="!apiConfigured && !previewMode" class="empty api-setup">Connect this frontend to a YVSOU-CMS server by setting <code>VITE_API_BASE_URL</code>. Local fixture mode is disabled by default.</p>
          <div class="columns">
            <section class="panel"><div class="panel-head"><div><h2>Recent content</h2><p>Your latest content updates</p></div><button class="link-button" @click="go('content')">View all →</button></div><div class="table-scroll"><table><thead><tr><th>CONTENT TITLE</th><th>DOMAIN</th><th>STATUS</th><th>UPDATED</th></tr></thead><tbody><tr v-for="post in posts" :key="post.id"><td><span class="doc">▤</span><b>{{ post.title }}</b></td><td>{{ post.domain }}</td><td><span class="status" :class="post.status.toLowerCase()">{{ post.status }}</span></td><td>{{ post.updated }}</td></tr></tbody></table></div></section>
            <section class="panel"><div class="panel-head"><div><h2>Quick actions</h2><p>Common workspace tasks</p></div></div><button class="quick" @click="go('domains')"><span class="qicon violet">⌘</span><span><b>Manage domains</b><small>Organize your content structure</small></span><i>→</i></button><button class="quick" @click="go('bookings')"><span class="qicon orange">▣</span><span><b>Review bookings</b><small>Check pending requests</small></span><i>→</i></button><button class="quick" @click="go('users')"><span class="qicon green">♙</span><span><b>Manage permissions</b><small>Users, groups and access rights</small></span><i>→</i></button></section>
          </div>
          <div class="system"><span><i></i><b>{{ apiConnected ? 'Connected to YVSOU-CMS API v1' : 'Demo environment' }}</b> · {{ apiConfigured ? (apiError || 'API base URL configured') : (previewMode ? 'Explicit local fixture mode; changes are not persisted.' : (apiError || 'API URL not configured')) }}</span><small>YVSOU-CMS · Vue administration frontend</small></div>
        </template>

        <template v-else-if="page==='domains'">
          <div class="page-head"><div><p class="eyebrow">WORKSPACE / STRUCTURE</p><h1>Domain management</h1><p class="muted">Find a domain by title, then add a subdirectory or publish content directly inside it.</p></div></div>
          <div class="domain-layout"><section class="panel">
            <div class="panel-head"><div><h2>Find a domain</h2><p>Search localized or original titles across all visible domains.</p></div><div class="domain-mode"><button class="secondary" :class="{active:domainViewMode==='search'}" @click="domainViewMode='search'">Search</button><button class="secondary" :class="{active:domainViewMode==='tree'}" @click="domainViewMode='tree'">Root tree</button></div></div>
            <template v-if="!domainTrashMode">
              <label v-if="domainViewMode==='search'" class="search domain-search">⌕ <input v-model="domainSearch" placeholder="Search domain title or numeric ID..." /></label>
              <template v-if="domainViewMode==='search'">
                <p v-if="!domainSearch.trim()" class="empty">Enter a title to find a domain anywhere in the hierarchy.</p>
                <button v-for="item in domainSearchResults" :key="item.domainid" class="tree-node domain-result" :class="{selected:selectedDomainRecord?.domainid===item.domainid}" @click="selectDomain(item.domainid)">
                  <span>▰</span><span class="domain-result-copy"><b>{{ item.title || item.original_title || ('Domain '+item.domainid) }}</b><small>{{ item.original_title || item.title }} · {{ item.domainid }}</small></span><span>→</span>
                </button>
                <p v-if="domainSearch.trim()&&!domainSearchResults.length" class="empty">No visible domain matches this title.</p>
              </template>
              <template v-else>
                <div class="root-entry"><b>⌂ Root directory</b><small>Top-level domains</small></div>
                <div v-for="node in visibleTree" :key="node.domainid" class="tree-group" :style="{marginLeft:(node.depth*15)+'px'}">
                  <button class="tree-node" :class="{selected:selectedDomainRecord?.domainid===node.domainid}" @click="selectDomain(node.domainid)">
                    <span v-if="domainHasChildren(node.domainid)" class="tree-expander" @click.stop="toggleDomainNode(node.domainid)">{{ expandedDomainIds.has(node.domainid)?'▾':'▸' }}</span><span v-else>·</span><b>▰ {{ node.title }}</b><small class="domain-path">{{ node.domainid }}</small>
                  </button>
                </div>
                <p v-if="!tree.length" class="empty">No active domains available.</p>
              </template>
            </template>
            <template v-else>
              <button v-for="domain in trashedDomainRecords" :key="domain.domainid" class="tree-node" :class="{selected:selectedDomain==='Domain '+domain.domainid}" @click="selectedDomain='Domain '+domain.domainid"><b>▰ Domain {{ domain.domainid }}</b><span class="status draft">Trash</span></button>
              <p v-if="!trashedDomainRecords.length" class="empty">Trash is empty.</p>
            </template>
            <div class="admin-subsection"><div class="domain-mode"><button class="secondary" :class="{active:!domainTrashMode}" @click="showActiveDomains">Active domains</button><button class="secondary" :class="{active:domainTrashMode}" @click="showDomainTrash">Trash</button></div></div>
          </section>
            <section class="panel"><div class="panel-head"><div><p class="eyebrow">SELECTED DOMAIN</p><h2>{{ selectedDomainRecord?.title || selectedDomain }}</h2><p v-if="selectedDomainRecord?.description" class="muted">{{ selectedDomainRecord.description }}</p></div><span class="status" :class="domainTrashMode?'draft':'published'">{{ domainTrashMode?'Trashed':'Active' }}</span></div><dl class="details"><div><dt>Dictionary identity</dt><dd>{{ (domainTrashMode ? selectedTrashedDomainRecord?.domainid : selectedDomainRecord?.domainid) || '—' }}</dd></div><div><dt>Original title</dt><dd>{{ selectedDomainRecord?.original_title || selectedDomainRecord?.title || '—' }}</dd></div><div><dt>Original language ID</dt><dd>{{ selectedDomainRecord?.original_lang ?? '—' }}</dd></div><div><dt>Parent domain</dt><dd>{{ selectedDomainParentId }}</dd></div><div><dt>Access model</dt><dd>Creator + directory rights</dd></div></dl>
              <dl v-if="selectedDomainPermissions" class="details"><div><dt>Read directory</dt><dd>{{ selectedDomainPermissions.read_directory ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Write directory</dt><dd>{{ selectedDomainPermissions.write_directory ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Add child</dt><dd>{{ selectedDomainPermissions.add_child ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Manage domain</dt><dd>{{ selectedDomainPermissions.manage_domain ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Manage members</dt><dd>{{ selectedDomainPermissions.manage_members ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Manage permissions</dt><dd>{{ selectedDomainPermissions.manage_permissions ? 'Allowed' : 'Not allowed' }}</dd></div></dl><p v-else-if="apiUser && permissionLoading" class="muted">Loading effective domain permissions…</p>
              <div class="callout"><b>Permission boundary</b><p>Directory write permission allows content operations inside this domain. Adding a child requires the separate child-domain permission. Domain lifecycle actions remain restricted to the creator unless the core explicitly grants an applicable capability.</p></div>
              <div class="domain-actions" v-if="!domainTrashMode && selectedDomainRecord">
                <button v-if="canCreateChildDomain" class="primary" @click="openCreateChildDomain">＋ Add subdirectory</button>
                <button v-if="canWriteContent" class="secondary" @click="openNewPostForSelectedDomain">＋ Post in this domain</button>
                <button v-if="mayManageSelectedDomain" class="secondary danger-outline" @click="trashSelectedDomain">Move to trash</button>
                <span v-if="apiUser&&!canCreateChildDomain&&!canWriteContent&&!mayManageSelectedDomain" class="muted">No write or management operations are available for this domain.</span>
              </div>
              <div class="domain-actions" v-else-if="domainTrashMode"><button v-if="mayManageSelectedTrashedDomain" class="secondary" @click="restoreSelectedDomain">Restore domain</button><button v-if="mayManageSelectedTrashedDomain" class="secondary danger-outline" @click="permanentlyDeleteSelectedDomain">Permanently delete</button><span v-else class="muted">The core has not granted domain-management permission.</span></div>
              <template v-if="apiUser && !domainTrashMode && selectedDomainRecord"><p v-if="domainAdministrationErrors.length" class="error" role="alert">{{ domainAdministrationErrors.join(' · ') }}</p><section v-if="hasApiScope('domains.members')" class="admin-subsection"><div class="panel-head"><div><h3>Membership</h3><p>Membership and requests for this domain.</p></div></div><p v-if="membershipStatus" class="muted">Your status: <b>{{ membershipStatus.state }}</b></p><div class="domain-actions" v-if="membershipStatus?.state==='not_a_member'"><button class="secondary" :disabled="membershipBusy" @click="performMembership(()=>joinDomain(selectedDomainRecord!.domainid),'Membership request submitted.')">Join domain</button></div><div class="domain-actions" v-else-if="membershipStatus?.state==='member'"><button class="secondary" :disabled="membershipBusy" @click="performMembership(()=>leaveDomain(selectedDomainRecord!.domainid),'You left the domain.')">Leave domain</button></div><template v-if="selectedDomainPermissions?.manage_members"><h4>Members</h4><div v-for="member in domainMembers" :key="member.id" class="grant-row"><span>{{ member.alias_name || member.name }} <small>#{{ member.id }}</small></span><button class="link-button" :disabled="membershipBusy" @click="performMembership(()=>removeDomainMember(selectedDomainRecord!.domainid,member.id),'Member removed.')">Remove</button></div><h4>Pending requests</h4><div v-for="member in membershipRequests" :key="member.id" class="grant-row"><span>{{ member.alias_name || member.name }} <small>#{{ member.id }}</small></span><button class="link-button" :disabled="membershipBusy" @click="performMembership(()=>approveDomainMembership(selectedDomainRecord!.domainid,member.id),'Membership approved.')">Approve</button></div><p v-if="!domainMembers.length && !membershipRequests.length" class="muted">No members or pending requests were returned.</p></template></section><section v-if="selectedDomainPermissions?.manage_permissions && hasApiScope('domains.permissions')" class="admin-subsection"><div class="panel-head"><div><h3>Permission grants</h3><p>Direct user and domain-group grants.</p></div></div><label>User ID<input v-model="grantUserId" inputmode="numeric" placeholder="Numeric user ID" /></label><button class="secondary" :disabled="grantsBusy" @click="addUserGrant">＋ Add user grant</button><label>Group domain path<input v-model="grantGroupId" placeholder="e.g. 12.34" /></label><button class="secondary" :disabled="grantsBusy" @click="addGroupGrant">＋ Add group grant</button><h4>User grants</h4><div v-for="grant in domainGrants.users" :key="grant.id" class="grant-row"><span>User #{{ grant.userid }}</span><button class="link-button" :disabled="grantsBusy" @click="deleteGrant('user',grant.id)">Remove</button></div><h4>Group grants</h4><div v-for="grant in domainGrants.groups" :key="grant.id" class="grant-row"><span>Domain {{ grant.grant_domain }}</span><button class="link-button" :disabled="grantsBusy" @click="deleteGrant('group',grant.id)">Remove</button></div><p v-if="!domainGrants.users.length && !domainGrants.groups.length" class="muted">No direct grants configured.</p></section></template>
            </section></div>
        </template>

        <template v-else-if="page==='media'">
          <div class="page-head"><div><p class="eyebrow">WORKSPACE / ASSETS</p><h1>Media library</h1><p class="muted">Manage files uploaded to your CMS account.</p></div><label v-if="hasApiScope('files.write')" class="primary upload-action">{{ mediaUploading?'Uploading…':'＋ Upload file' }}<input type="file" :disabled="mediaUploading" @change="uploadMedia" /></label></div>
          <section class="panel"><div class="panel-head"><div><h2>Your files</h2><p>Private uploads associated with your account.</p></div><button class="secondary" :disabled="mediaLoading" @click="loadMediaFiles">Refresh</button></div><p v-if="mediaLoading" class="muted">Loading files…</p><p v-else-if="!mediaFiles.length" class="empty">No files have been uploaded yet.</p><div v-else class="table-scroll"><table><thead><tr><th>FILE NAME</th><th>TYPE</th><th>ACTIONS</th></tr></thead><tbody><tr v-for="file in mediaFiles" :key="file.id"><td><b>{{ file.download_name }}</b><small>#{{ file.id }}</small></td><td>{{ file.extension.toUpperCase() }}</td><td><button class="link-button" @click="downloadMediaFile(file)">Download</button><button v-if="hasApiScope('files.write')" class="link-button danger" @click="deleteMediaFile(file)">Delete</button></td></tr></tbody></table></div></section>
        </template>

        <template v-else-if="page==='content'">
          <div class="page-head"><div><p class="eyebrow">WORKSPACE / PUBLISHING</p><h1>Content</h1><p class="muted">Create, organize and publish pages across your domains.</p></div><button v-if="canWriteContent" class="primary" @click="createOpen=true">＋ Create content</button></div>
          <section class="panel"><div class="toolbar"><label class="search">⌕ <input v-model="search" placeholder="Search published content..." @keyup.enter="runContentSearch" /></label><button v-if="apiConfigured" class="secondary" @click="runContentSearch">Search</button><button v-else class="secondary" @click="notify('Additional filters are planned.')">☷ Filters</button></div><div class="table-scroll"><table><thead><tr><th>TITLE</th><th>DOMAIN</th><th>STATUS</th><th>LAST UPDATED</th><th></th></tr></thead><tbody><tr v-for="post in visiblePosts" :key="post.id"><td><span class="doc">▤</span><b>{{ post.title }}</b></td><td>{{ post.domain }}</td><td><span class="status" :class="post.status.toLowerCase()">{{ post.status }}</span></td><td>{{ post.updated }}</td><td><button v-if="canWriteContent" class="link-button" @click="openEditPost(post)">Edit</button><button v-if="!apiConfigured || (apiUser && hasApiScope('bookings.write'))" class="link-button" @click="requestFile(post.id)">Request file</button></td></tr><tr v-if="!visiblePosts.length"><td colspan="5" class="empty">No content matches your search.</td></tr></tbody></table></div></section>
        </template>

        <template v-else-if="page==='messages'">
          <div class="page-head"><div><p class="eyebrow">COMMUNICATION / INBOX</p><h1>Messages & notifications</h1><p class="muted">Read messages and notifications addressed to your account.</p></div><span class="status review">{{ unreadCount }} unread</span></div>
          <section class="panel"><div class="panel-head"><div><h2>Inbox</h2><p>Messages and system notifications returned by the CMS API.</p></div><div class="domain-mode"><button class="secondary" :class="{active:messageView==='messages'}" @click="messageView='messages'">Messages</button><button class="secondary" :class="{active:messageView==='notifications'}" @click="messageView='notifications'">Notifications</button></div></div><p v-if="messagesLoading" class="muted">Loading communication…</p><template v-else-if="messageView==='messages'"><p v-if="!messages.length" class="empty">No messages found.</p><div v-for="message in messages" :key="message.msgid" class="grant-row"><div><b>{{ message.msg_content || 'Message' }}</b><small>From #{{ message.from_userid }} · To #{{ message.to_userid }} · {{ message.dtime || '' }}</small><span class="status" :class="message.msg_handled?'published':'pending'">{{ message.msg_handled?'Read':'Unread' }}</span></div><div><button v-if="message.to_userid===apiUser?.id && !message.msg_handled" class="link-button" @click="markReadMessage(message)">Mark read</button><button v-if="message.from_userid===apiUser?.id || apiUser?.role==='admin'" class="link-button danger" @click="removeMessage(message)">Delete</button></div></div></template><template v-else><p v-if="!notifications.length" class="empty">No unread notifications.</p><div v-for="notification in notifications" :key="notification.msgid" class="grant-row"><div><b>{{ notification.msg_content || 'Notification' }}</b><small>{{ notification.dtime || '' }}</small></div><button class="link-button" @click="markReadNotification(notification)">Mark read</button></div></template></section>
          <section v-if="hasApiScope('messages.write')" class="panel"><div class="panel-head"><div><h2>Compose message</h2><p>Send a private message to another registered user.</p></div></div><label>Recipient user ID<input v-model="messageRecipient" inputmode="numeric" placeholder="Numeric user ID" /></label><label>Message<textarea v-model="messageContent" rows="4" maxlength="60000" placeholder="Write your message…"></textarea></label><button class="primary" :disabled="messageSending" @click="sendNewMessage">{{ messageSending?'Sending…':'Send message' }}</button></section>
        </template>

        <template v-else-if="page==='bookings'">
          <div class="page-head"><div><p class="eyebrow">MANAGEMENT / OPERATIONS</p><h1>Bookings</h1><p class="muted">Review requests and manage booking status.</p></div><button class="secondary" disabled title="Booking export is not implemented yet">↓ Export unavailable</button></div>
          <div class="metrics three"><article class="metric"><div>Total requests</div><strong>{{ bookings.length }}</strong><small>All accessible booking requests</small></article><article class="metric"><div>Pending review</div><strong>{{ bookings.filter(item=>item.rawStatus==='pending').length }}</strong><small>Awaiting provider action</small></article><article class="metric"><div>Files relayed</div><strong>{{ bookings.filter(item=>item.rawStatus==='relay').length }}</strong><small>Ready for participant download</small></article></div>
          <section class="panel"><div class="toolbar"><label class="search">⌕ <input v-model="search" placeholder="Search bookings..." /></label><button class="secondary" disabled title="Booking date filters are not implemented yet">▦ Date range unavailable</button></div><div class="table-scroll"><table><thead><tr><th>BOOKING ID</th><th>CUSTOMER</th><th>SERVICE</th><th>DATE</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody><tr v-for="item in visibleBookings" :key="item.id"><td><b>{{ item.id }}</b></td><td>{{ item.customer }}</td><td>{{ item.service }}</td><td>{{ item.date }}</td><td><span class="status" :class="item.status.toLowerCase()">{{ item.status }}</span></td><td><template v-if="apiConfigured && apiUser"><button v-if="item.rawStatus==='relay'" class="link-button" @click="downloadBooking(item.id)">Download file</button><label v-else-if="item.providerId===apiUser.id" class="link-button upload-action">Upload file<input type="file" accept=".pdf,.doc,.docx,.txt,.rtf,.png,.jpg,.jpeg" @change="uploadBooking($event,item.id)" /></label><span v-else>Waiting for owner</span></template><button v-else class="link-button" @click="toggleBooking(item.id)">{{ item.status==='Pending'?'Confirm':'Reopen' }}</button></td></tr><tr v-if="!visibleBookings.length"><td colspan="6" class="empty">No bookings match your search.</td></tr></tbody></table></div></section>
        </template>

        <template v-else-if="page==='users'">
          <div class="page-head"><div><p class="eyebrow">MANAGEMENT / ACCESS CONTROL</p><h1>Users & rights</h1><p class="muted">Manage workspace members and their access boundaries.</p></div><button v-if="canManageUsers" class="primary" @click="openCreateUser">＋ Add user</button></div>
          <section v-if="permissionSnapshot" class="panel"><div class="panel-head"><div><h2>Current token scopes</h2><p>Scopes attached to this single login token, returned by the core API.</p></div></div><div class="domain-actions"><span v-for="scope in permissionSnapshot.api_scopes" :key="scope" class="status review">{{ scope }}</span><span v-if="!permissionSnapshot.api_scopes.length" class="muted">No API scopes are assigned to this token.</span></div></section><section v-if="apiUser && selectedDomainPermissions" class="panel"><div class="panel-head"><div><h2>Selected domain permissions</h2><p>Effective permissions returned by the core for {{ selectedDomainPermissions.id }}.</p></div></div><dl class="details"><div><dt>Read directory</dt><dd>{{ selectedDomainPermissions.read_directory ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Write directory</dt><dd>{{ selectedDomainPermissions.write_directory ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Add child domain</dt><dd>{{ selectedDomainPermissions.add_child ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Manage domain</dt><dd>{{ selectedDomainPermissions.manage_domain ? 'Allowed' : 'Not allowed' }}</dd></div><div><dt>Manage members / permissions</dt><dd>{{ selectedDomainPermissions.manage_members && selectedDomainPermissions.manage_permissions ? 'Allowed' : 'Not allowed' }}</dd></div></dl></section><section v-if="apiConfigured && apiUser && hasApiScope('users.read')" class="panel"><div class="panel-head"><div><h2>Users</h2><p>Live user records returned by the CMS API.</p></div></div><div v-if="!apiUsers.length" class="empty">No users were returned.</div><div v-else class="table-scroll"><table><thead><tr><th>USER</th><th>EMAIL</th><th>ROLE</th><th>ACTIONS</th></tr></thead><tbody><tr v-for="user in apiUsers" :key="user.id"><td><b>{{ user.name }}</b><small v-if="user.alias_name">{{ user.alias_name }}</small></td><td>{{ user.email }}</td><td>{{ user.role || 'Member' }}</td><td><button v-if="canManageUsers" class="link-button" @click="openEditUser(user)">Edit</button><button v-if="canManageUsers && user.id!==apiUser?.id" class="link-button danger" @click="deleteUser(user)">Delete</button></td></tr></tbody></table></div></section><section v-else-if="previewMode" class="panel"><div class="panel-head"><div><h2>Permission model preview</h2><p>Illustrative role examples only; not live user records.</p></div></div><div class="roles"><article><span class="role-icon violet">♙</span><b>Administrator</b><p>Full workspace configuration and user management.</p><small>FULL ACCESS</small></article><article><span class="role-icon blue">✎</span><b>Domain creator</b><p>Can update domains they created and manage their content.</p><small>CREATOR RIGHTS</small></article><article><span class="role-icon green">▤</span><b>Directory writer</b><p>Can create and edit files in permitted directories, not edit the domain itself.</p><small>WRITEDIR</small></article></div></section>
        </template>

        <template v-else-if="page==='settings'">
          <div class="page-head"><div><p class="eyebrow">MANAGEMENT / CONFIGURATION</p><h1>Settings</h1><p class="muted">Workspace configuration and platform preferences.</p></div></div>
          <section v-if="permissionSnapshot" class="panel"><div class="panel-head"><div><h2>Current API token scopes</h2><p>These are the endpoint scopes attached to your single login token.</p></div></div><div class="domain-actions"><span v-for="scope in permissionSnapshot.api_scopes" :key="scope" class="status review">{{ scope }}</span><span v-if="!permissionSnapshot.api_scopes.length" class="muted">No API scopes are assigned to this token.</span></div><p class="muted">Domain permissions are loaded separately when you select a domain. API scopes do not grant access to every domain.</p></section>
          <section v-if="hasApiScope('tokens.manage')" class="panel"><div class="panel-head"><div><h2>API tokens</h2><p>Create narrowly scoped tokens for integrations. A newly issued token is shown only once.</p></div><button class="primary" @click="openTokenEditor">＋ Create token</button></div><p v-if="tokensLoading" class="muted">Loading API tokens…</p><p v-else-if="!apiTokens.length" class="empty">No API tokens found.</p><div v-else class="table-scroll"><table><thead><tr><th>NAME</th><th>SCOPES</th><th>EXPIRES</th><th>STATUS</th><th></th></tr></thead><tbody><tr v-for="token in apiTokens" :key="token.id"><td><b>{{ token.name }}</b><small>#{{ token.id }}</small></td><td>{{ token.scopes.join(', ') }}</td><td>{{ token.expires_at || 'No expiry reported' }}</td><td><span class="status" :class="token.is_revoked?'draft':'published'">{{ token.is_revoked?'Revoked':'Active' }}</span></td><td><button v-if="!token.is_revoked" class="link-button danger" @click="revokeToken(token)">Revoke</button></td></tr></tbody></table></div></section>
          <section class="panel"><div class="panel-head"><div><h2>Platform settings</h2><p>System-wide settings are not yet exposed through the versioned headless API.</p></div></div><p class="muted">The fields below are read-only placeholders until the same settings services are available to both Blade and Vue.</p></section>
          <section class="panel settings"><div><span><b>Workspace name</b><small>Displayed in the administration sidebar.</small></span><input value="Hangzhou Workspace" disabled /></div><div><span><b>Default language</b><small>Initial browser interface language.</small></span><select disabled><option>English</option><option>简体中文</option></select></div><div><span><b>Public registration</b><small>Allow visitors to request an account.</small></span><input type="checkbox" checked disabled /></div><div><span><b>Demo data</b><small>Explicit local fixture mode; not persisted.</small></span><span class="status pending">Enabled</span></div></section>
        </template>

        <template v-else>
          <div class="page-head"><div><p class="eyebrow">PUBLIC EXPERIENCE</p><h1>Website preview</h1><p class="muted">A first look at the public-facing YVSOU-CMS experience.</p></div><span class="demo">PREVIEW</span></div>
          <section class="website"><div class="web-nav"><span class="brand-mark">Y</span><b>YVSOU</b><nav><a>Home</a><a>About</a><a>Knowledge</a><a>Contact</a></nav><button class="primary" @click="notify('Public navigation is a visual prototype.')">Explore</button></div><div class="hero"><p class="eyebrow">A FLEXIBLE CONTENT PLATFORM</p><h2>Build your digital<br/><em>experience.</em></h2><p>Organize knowledge, publish content and connect people through a flexible domain-based platform.</p><button class="primary" @click="go('domains')">Explore domains →</button></div><div class="web-cards"><article><small>01 / STRUCTURE</small><h3>Organized knowledge</h3><p>Build a clear hierarchy for content and resources.</p></article><article><small>02 / ACCESS</small><h3>Rights that make sense</h3><p>Give people the access they need, at the right level.</p></article><article><small>03 / LANGUAGES</small><h3>Ready for the world</h3><p>Present content in the language your audience prefers.</p></article></div></section>
        </template>
      </div>
    </main>

    <div v-if="loginOpen" class="overlay" @click.self="loginOpen=false"><div class="modal"><button class="close" @click="loginOpen=false">×</button><p class="eyebrow">YVSOU-CMS API V1</p><h2>Connect your workspace</h2><p class="muted">Sign in with an existing CMS account. Use only in a trusted environment; browser token storage is not yet production-hardened.</p><label>Email<input v-model="loginEmail" type="email" autocomplete="username" placeholder="you@example.com" /></label><label>Password<input v-model="loginPassword" type="password" autocomplete="current-password" @keyup.enter="submitLogin" /></label><p v-if="apiError" class="muted">{{ apiError }}</p><div class="modal-actions"><button class="secondary" @click="loginOpen=false">Cancel</button><button class="primary" :disabled="loginBusy || !loginEmail || !loginPassword" @click="submitLogin">{{ loginBusy ? 'Connecting…' : 'Sign in' }}</button></div></div></div>
    <div v-if="tokenEditorOpen" class="overlay" @click.self="tokenEditorOpen=false;issuedToken=null"><div class="modal"><button class="close" @click="tokenEditorOpen=false;issuedToken=null">×</button><p class="eyebrow">API ACCESS</p><h2>{{ issuedToken?'Token created':'Create API token' }}</h2><template v-if="issuedToken"><p class="muted">Copy this token now. It will not be returned again.</p><textarea readonly rows="3" :value="issuedToken.access_token"></textarea><button class="secondary" @click="copyIssuedToken">Copy token</button><p class="muted">Name: {{ issuedToken.name }} · Expires in {{ issuedToken.expires_in_days }} days</p><div class="modal-actions"><button class="primary" @click="tokenEditorOpen=false;issuedToken=null">I have copied it</button></div></template><template v-else><label>Token name<input v-model="tokenName" placeholder="Integration name" /></label><label>Expiry<select v-model.number="tokenExpiry"><option :value="7">7 days</option><option :value="30">30 days</option><option :value="90">90 days</option><option :value="365">365 days</option></select></label><fieldset><legend>Allowed scopes</legend><label v-for="scope in availableTokenScopes" :key="scope" class="scope-option"><input v-model="tokenScopes" type="checkbox" :value="scope" />{{ scope }}</label></fieldset><div class="modal-actions"><button class="secondary" @click="tokenEditorOpen=false">Cancel</button><button class="primary" :disabled="tokenSaving" @click="saveApiToken">{{ tokenSaving?'Creating…':'Create token' }}</button></div></template></div></div>
    <div v-if="userEditorOpen" class="overlay" @click.self="userEditorOpen=false"><div class="modal"><button class="close" @click="userEditorOpen=false">×</button><p class="eyebrow">USER ADMINISTRATION</p><h2>{{ editingUserId===null?'Create user':'Edit user' }}</h2><label>Name<input v-model="userName" autocomplete="name" /></label><label>Alias<input v-model="userAlias" /></label><label>Email<input v-model="userEmail" type="email" autocomplete="email" /></label><label>Password<input v-model="userPassword" type="password" :autocomplete="editingUserId===null?'new-password':'new-password'" :placeholder="editingUserId===null?'Required for new user':'Leave blank to keep current password'" /></label><label v-if="editingUserId!==null">Role<select v-model="userRole"><option value="user">User</option><option value="admin">Administrator</option></select></label><div class="modal-actions"><button class="secondary" @click="userEditorOpen=false">Cancel</button><button class="primary" :disabled="userSaving" @click="saveUser">{{ userSaving?'Saving…':'Save user' }}</button></div></div></div>
    <div v-if="createOpen" class="overlay" @click.self="createOpen=false"><div class="modal"><button class="close" @click="createOpen=false">×</button><p class="eyebrow">NEW CONTENT</p><h2>Create a page</h2><p class="muted">Start a new draft in your workspace.</p><label>Page title<input v-model="postTitle" autofocus placeholder="Enter a page title"/></label><label>Content<textarea v-model="postContent" rows="6" placeholder="Write your content..."></textarea></label><label>Domain<select v-model="selectedDomain"><option v-for="node in tree" :key="node.domainid" :value="'Domain '+node.domainid">{{ node.title }} · {{ node.domainid }}</option></select></label><div class="modal-actions"><button class="secondary" @click="createOpen=false">Cancel</button><button class="primary" :disabled="savingPost" @click="savePost">{{ savingPost?'Saving…':(editingPostId===null?'Create':'Save changes') }}</button></div></div></div>
    <div v-if="domainCreateOpen" class="overlay" @click.self="domainCreateOpen=false"><div class="modal"><button class="close" @click="domainCreateOpen=false">×</button><p class="eyebrow">DOMAIN MANAGEMENT</p><h2>Create a domain</h2><label>Parent domain<select v-model="domainParent"><option value="">Select parent</option><option v-for="item in domainRecords" :key="item.domainid" :value="item.domainid">{{ (item.title || item.original_title || 'Domain')+' · '+item.domainid }}</option></select></label><label>Original title<input v-model="domainTitle" placeholder="Domain title" /></label><label>Language<select v-model.number="domainLanguage"><option :value="30">English</option><option :value="1">简体中文</option><option :value="2">繁體中文</option><option :value="5">日本語</option><option :value="10">한국어</option></select></label><label>Description<textarea v-model="domainDescription" rows="3"></textarea></label><div class="modal-actions"><button class="secondary" @click="domainCreateOpen=false">Cancel</button><button class="primary" :disabled="savingDomain" @click="saveNewDomain">{{ savingDomain?'Creating…':'Create domain' }}</button></div></div></div>
    <div v-if="notice" class="toast">✓ {{ notice }}</div>
  </div>
</template>
