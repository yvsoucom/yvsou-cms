// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import "testing"

func TestPlanPluginIdentityAllocatesOnlyInsideReservedRanges(t *testing.T) {
	got, err := planPluginIdentity("EduPlugin", identityRange{First: 20000, Last: 20002}, identityRange{First: 21000, Last: 21002}, nil, map[uint32]bool{20000: true}, map[uint32]bool{21000: true})
	if err != nil { t.Fatal(err) }
	if got.UID != 20001 || got.GID != 21001 { t.Fatalf("unexpected identity: %#v", got) }
}

func TestPlanPluginIdentityReusesPersistedAssignment(t *testing.T) {
	assignments := map[string]pluginIdentity{"EduPlugin": {UID: 20002, GID: 21002}}
	got, err := planPluginIdentity("EduPlugin", identityRange{First: 20000, Last: 20010}, identityRange{First: 21000, Last: 21010}, assignments, nil, nil)
	if err != nil { t.Fatal(err) }
	if got != assignments["EduPlugin"] { t.Fatalf("persisted identity changed: %#v", got) }
}

func TestPlanPluginIdentityRejectsOutOfRangeAndCollisions(t *testing.T) {
	uidRange := identityRange{First: 20000, Last: 20010}
	gidRange := identityRange{First: 21000, Last: 21010}
	cases := []map[string]pluginIdentity{
		{"EduPlugin": {UID: 19999, GID: 21001}},
		{"EduPlugin": {UID: 20001, GID: 21001}, "MoneyPlugin": {UID: 20001, GID: 21002}},
		{"EduPlugin": {UID: 20001, GID: 21001}, "MoneyPlugin": {UID: 20002, GID: 21001}},
	}
	for _, assignments := range cases {
		if _, err := planPluginIdentity("NewPlugin", uidRange, gidRange, assignments, nil, nil); err == nil { t.Fatalf("accepted unsafe assignments: %#v", assignments) }
	}
}

func TestPlanPluginIdentityFailsOnHostAccountConflictOrExhaustion(t *testing.T) {
	uidRange := identityRange{First: 20000, Last: 20000}
	gidRange := identityRange{First: 21000, Last: 21000}
	if _, err := planPluginIdentity("EduPlugin", uidRange, gidRange, nil, map[uint32]bool{20000: true}, nil); err == nil { t.Fatal("host UID conflict was ignored") }
	if _, err := planPluginIdentity("EduPlugin", uidRange, gidRange, nil, nil, map[uint32]bool{21000: true}); err == nil { t.Fatal("host GID conflict was ignored") }
}

func TestPlanPluginIdentityRejectsUnsafeNamesAndRanges(t *testing.T) {
	if _, err := planPluginIdentity("../plugin", identityRange{First: 20000, Last: 20010}, identityRange{First: 21000, Last: 21010}, nil, nil, nil); err == nil { t.Fatal("unsafe plugin name was accepted") }
	if _, err := planPluginIdentity("EduPlugin", identityRange{First: 1000, Last: 20000}, identityRange{First: 21000, Last: 21010}, nil, nil, nil); err == nil { t.Fatal("system UID range was accepted") }
}
